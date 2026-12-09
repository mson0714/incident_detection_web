<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\CctvController;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();
        return response()->json(['status' => 'ok', 'database' => 'ok']);
    } catch (\Throwable) {
        return response()->json(['status' => 'error', 'database' => 'unavailable'], 503);
    }
});
Route::get('/cctv', [CctvController::class, 'index']);
Route::get('/cctv/{id}/playback', [CctvController::class, 'playback'])->where('id', '[A-Za-z0-9_-]{1,40}')->middleware('throttle:30,1');

Route::prefix('v1/flood')->group(function () {
    Route::get('/health', [\App\Http\Controllers\FloodController::class, 'health']);
    Route::middleware(\App\Http\Middleware\FloodApiToken::class)->group(function () {
        foreach (['cameras' => 'Camera', 'datasets' => 'Dataset', 'models' => 'Model', 'predictions' => 'Prediction'] as $resource => $method) {
            Route::get('/'.$resource, [\App\Http\Controllers\FloodController::class, $resource]);
            Route::post('/'.$resource, [\App\Http\Controllers\FloodController::class, 'store'.$method]);
        }
    });
});

// The accident video model posts confirmed events here (bearer token, idempotent per camera + worker_event_id).
Route::post('v1/accident/events', [\App\Http\Controllers\AccidentController::class, 'store'])
    ->middleware([\App\Http\Middleware\AccidentApiToken::class, 'throttle:60,1']);
