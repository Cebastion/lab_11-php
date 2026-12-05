<?php

use App\Http\Controllers\ExternalApiController;
use Illuminate\Support\Facades\Route;

// ... існуючі маршрути Task Tracker ...

// Інтеграція із зовнішнім API (префікс /api додається автоматично)
Route::prefix('external')->group(function () {
    Route::get('/tasks', [ExternalApiController::class, 'index']);
    Route::get('/tasks/{id}', [ExternalApiController::class, 'show'])->whereNumber('id');
    Route::post('/tasks/export', [ExternalApiController::class, 'export']);
});
