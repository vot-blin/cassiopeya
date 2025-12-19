<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\IssController;

// Редирект с главной на ISS
Route::get('/', function () {
    return redirect()->route('iss.index');
});

// Группа маршрутов МКС
Route::get('/iss', [IssController::class, 'index'])->name('iss.index');
Route::get('/iss/export', [IssController::class, 'export'])->name('iss.export');