<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // 1. Получаем параметры из запроса (фильтры)
        $search = $request->input('search');
        $sortBy = $request->input('sort_by', 'id'); 
        $sortOrder = $request->input('sort_order', 'desc'); 

        // 2. Строим запрос к БД
        // БЫЛО: $query = DB::table('osdr_items');
        // СТАЛО: (таблица с координатами МКС)
        $query = DB::table('iss_fetch_log');   // <--- ИСПРАВЛЕНИЕ ЗДЕСЬ

        // Реализация ПОИСКА (ТЗ п. 1.6)
        if ($search) {
            $query->where('visibility', 'ilike', "%{$search}%")
                  // Теперь это сработает, так как в iss_fetch_log эти поля есть
                  ->orWhere('latitude', 'like', "%{$search}%") 
                  ->orWhere('longitude', 'like', "%{$search}%");
        }

        // Реализация СОРТИРОВКИ (ТЗ п. 1.5)
        $allowedSorts = ['id', 'latitude', 'longitude', 'visibility'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Пагинация
        $records = $query->paginate(15)->appends($request->all());

        // 3. Возвращаем View (страницу)
        return view('dashboard', [
            'records' => $records,
            'search' => $search,
            'sortBy' => $sortBy,
            'sortOrder' => $sortOrder
        ]);
    }
}