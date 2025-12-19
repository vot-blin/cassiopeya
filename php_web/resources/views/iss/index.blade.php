<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>ISS Tracker | Dashboard</title>
    
    <!-- Подключаем стили карты Leaflet -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    
    <style>
        /* CSS Визуализация */
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; color: #333; margin: 0; padding: 20px; }
        .container { max-width: 1200px; margin: 0 auto; }
        
        /* Карточки */
        .card { background: white; border-radius: 12px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); padding: 20px; margin-bottom: 20px; animation: fadeIn 0.8s ease-out; }
        
        /* КАРТА */
        #issMap { 
            height: 400px; /* Обязательно задаем высоту */
            width: 100%; 
            border-radius: 8px; 
            z-index: 1;
        }

        /* Таблица */
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f8f9fa; cursor: pointer; }
        
        /* Статусы */
        .badge { padding: 5px 10px; border-radius: 20px; font-size: 0.85em; font-weight: bold; }
        .badge-day { background: #d4edda; color: #155724; }
        .badge-night { background: #cce5ff; color: #004085; }

        /* Анимация */
        .table-row { transition: background 0.3s; }
        .table-row:hover { background: #f1f3f5; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        /* Элементы управления */
        .controls { display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap; }
        input[type="text"] { padding: 10px; border: 1px solid #ccc; border-radius: 6px; flex: 1; }
        select, button { padding: 10px; border: 1px solid #ccc; border-radius: 6px; cursor: pointer; }
        button { background: #007bff; color: white; border: none; }
        .btn-export { background: #28a745; text-decoration: none; padding: 10px 20px; color: white; border-radius: 6px; display: inline-block;}
    </style>
</head>
<body>
    <div class="container">
        <h1>🛰️ Мониторинг МКС (Live Map)</h1>
        
        <!-- Блок с картой -->
        <div class="card">
            <div id="issMap"></div>
            <p style="text-align: center; margin-top: 10px; color: #666;">
                Последнее обновление: {{ $records->first() ? \Carbon\Carbon::parse($records->first()->fetched_at)->format('H:i:s') : 'Нет данных' }}
            </p>
        </div>

        <!-- Поиск и фильтры -->
        <div class="card">
            <form method="GET" class="controls">
                <input type="text" name="search" placeholder="Поиск по дате..." value="{{ $search }}">
                <select name="sort" onchange="this.form.submit()">
                    <option value="id" {{ $sortColumn == 'id' ? 'selected' : '' }}>Сорт: ID</option>
                    <option value="fetched_at" {{ $sortColumn == 'fetched_at' ? 'selected' : '' }}>Сорт: Дата</option>
                </select>
                <select name="direction" onchange="this.form.submit()">
                    <option value="desc" {{ $sortDirection == 'desc' ? 'selected' : '' }}>Новые сверху</option>
                    <option value="asc" {{ $sortDirection == 'asc' ? 'selected' : '' }}>Старые сверху</option>
                </select>
                <button type="submit">Найти</button>
                <a href="{{ route('iss.export') }}" class="btn-export">📥 Скачать CSV (Legacy)</a>
            </form>
        </div>

        <!-- Таблица данных -->
        <div class="card">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Широта (Lat)</th>
                        <th>Долгота (Lon)</th>
                        <th>Видимость</th>
                        <th>Время (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $record)
                    @php $data = json_decode($record->payload); @endphp
                    <tr class="table-row">
                        <td>#{{ $record->id }}</td>
                        <td>{{ number_format($data->latitude ?? $data->lat ?? 0, 4) }}</td>
                        <td>{{ number_format($data->longitude ?? $data->lon ?? 0, 4) }}</td>
                        <td>
                            @if(isset($data->visibility) && strtolower(trim($data->visibility)) == 'daylight')
                                <span class="badge badge-day">☀️ День</span>
                            @else
                                <span class="badge badge-night">🌑 Ночь/Тень</span>
                            @endif
                        </td>
                        <td>{{ \Carbon\Carbon::parse($record->fetched_at)->format('d.m.Y H:i:s') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5">Нет данных для отображения</td></tr>
                    @endforelse
                </tbody>
            </table>
            
            <div style="margin-top: 15px;">
                {{ $records->appends(request()->input())->links('pagination::simple-bootstrap-5') }}
            </div>
        </div>
    </div>

    <!-- Скрипт карты Leaflet -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    
    <script>
        // Получаем последние координаты из PHP (берем первую запись из коллекции)
        @if($records->count() > 0)
            @php 
                $latest = json_decode($records->first()->payload); 
                $lat = $latest->latitude ?? $latest->lat ?? 0;
                $lon = $latest->longitude ?? $latest->lon ?? 0;
            @endphp
            
            var lat = {{ $lat }};
            var lon = {{ $lon }};

            // Инициализация карты
            var map = L.map('issMap').setView([lat, lon], 3);

            // Добавляем слой OpenStreetMap
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="http://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(map);

            // Добавляем иконку МКС (маркер)
            var marker = L.marker([lat, lon]).addTo(map);
            marker.bindPopup("<b>МКС сейчас здесь</b><br>Lat: " + lat + "<br>Lon: " + lon).openPopup();

        @else
            // Если данных нет, показываем карту мира по умолчанию
            var map = L.map('issMap').setView([0, 0], 2);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png').addTo(map);
        @endif
    </script>
</body>
</html>