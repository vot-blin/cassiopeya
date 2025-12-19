<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class IssController extends Controller
{
    public function index(Request $request)
    {
        // 1. Сортировка и Фильтрация
        $sortColumn = $request->input('sort', 'id'); // По умолчанию ID
        $sortDirection = $request->input('direction', 'desc');
        $search = $request->input('search');

        // Разрешенные колонки для сортировки (безопасность)
        $allowedSorts = ['id', 'fetched_at'];
        if (!in_array($sortColumn, $allowedSorts)) $sortColumn = 'id';

        // 2. Query Builder
        $query = DB::table('iss_fetch_log');

        // Поиск по дате (ключевое слово)
        if ($search) {
            $query->where('fetched_at', 'ilike', '%' . $search . '%');
        }

        // Применяем сортировку
        $records = $query->orderBy($sortColumn, $sortDirection)->paginate(15);

        // 3. Подготовка данных для графиков (последние 50 точек)
        $chartData = DB::table('iss_fetch_log')
            ->orderBy('id', 'desc')
            ->limit(50)
            ->get()
            ->reverse() // Чтобы график шел слева направо по времени
            ->map(function($item) {
                $json = json_decode($item->payload);
                return [
                    'time' => \Carbon\Carbon::parse($item->fetched_at)->format('H:i:s'),
                    'lat' => $json->latitude ?? $json->lat ?? 0,
                    'lon' => $json->longitude ?? $json->lon ?? 0
                ];
            });

        return view('iss.index', compact('records', 'chartData', 'sortColumn', 'sortDirection', 'search'));
    }

    public function export()
    {
        $fileName = 'iss_log_' . date('Y-m-d_H-i') . '.csv';

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $columns = ['Timestamp (Unix)', 'ID', 'Latitude', 'Longitude', 'Is Daylight (Boolean)', 'Raw Date'];

        $callback = function() use ($columns) {
            $file = fopen('php://output', 'w');
            // BOM для корректного открытия в Excel на Windows
            fputs($file, "\xEF\xBB\xBF"); 
            fputcsv($file, $columns, ';'); // Используем точку с запятой для Excel

            DB::table('iss_fetch_log')->orderBy('id', 'desc')->chunk(1000, function($rows) use ($file) {
                foreach ($rows as $row) {
                    $json = json_decode($row->payload);
                    
                    // ЛОГИКА "Pascal-Legacy": Строгая типизация
                    $isDaylight = (isset($json->visibility) && strtolower(trim($json->visibility)) == 'daylight');
                    
                    fputcsv($file, [
                        // Время и даты timestamp
                        \Carbon\Carbon::parse($row->fetched_at)->timestamp,
                        
                        // Числа
                        $row->id,
                        floatval($json->latitude ?? $json->lat ?? 0),
                        floatval($json->longitude ?? $json->lon ?? 0),
                        
                        // Логические блоки: ИСТИНА и ЛОЖЬ
                        $isDaylight ? 'ИСТИНА' : 'ЛОЖЬ',
                        
                        // Строки - текст
                        $row->fetched_at
                    ], ';');
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}