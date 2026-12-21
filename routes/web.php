<?php

use App\Http\Controllers\LandingController;
use App\Http\Controllers\OperatorSessionController;
use App\Http\Controllers\RedlightController;
use App\Http\Controllers\RedlightLiveController;
use App\Http\Controllers\TrafficReviewController;
use App\Http\Controllers\HelmetController;
use Illuminate\Support\Facades\Route;

// Home page: the WebGL landing built from resources/landing.
Route::get('/', LandingController::class);

// The dashboard (Vue). Its views are hash routes on /dashboard; CCTV has a path of its own.
Route::view('/dashboard', 'app')->middleware('cache.headers:private;no_store');
Route::view('/dashboard/cctv', 'app')->middleware('cache.headers:private;no_store');
Route::redirect('/van-hanh/no-helmet', '/dashboard?clip=1#incident-helmet');

Route::get('/dang-nhap', [OperatorSessionController::class, 'create'])->name('login');
Route::post('/dang-nhap', [OperatorSessionController::class, 'store'])->middleware('throttle:8,1');
Route::get('/dang-ky', [\App\Http\Controllers\RegisterController::class, 'create'])->name('register');
Route::post('/dang-ky', [\App\Http\Controllers\RegisterController::class, 'store'])->middleware('throttle:5,1');
Route::post('/dang-xuat', [OperatorSessionController::class, 'destroy'])->name('logout');

$operators = ['auth', 'can:operate-redlight', 'cache.headers:private;no_store'];
Route::prefix('van-hanh')->middleware($operators)->group(function () {
    Route::redirect('phan-tich-clip', '/dashboard?clip=1#incident-redlight')->name('ops.analyze');
    Route::get('cctv', function (\Illuminate\Http\Request $request) {
        $camera = $request->validate(['camera' => 'nullable|string|alpha_dash:ascii|max:40'])['camera'] ?? null;
        return redirect('/dashboard'.($camera ? '?liveCamera='.rawurlencode($camera) : '').'#incident-redlight');
    })->name('ops.live');
    Route::get('canh-bao', [TrafficReviewController::class, 'index'])->name('ops.events');
    Route::prefix('canh-bao/{event}')->where(['event' => '[a-f0-9]{64}'])->controller(TrafficReviewController::class)->group(function () {
        Route::get('/', 'show')->name('ops.show');
        Route::get('anh', 'evidence')->name('ops.evidence');
        Route::post('xac-minh', 'review')->name('ops.review');
        Route::post('ghi-chu', 'note')->name('ops.note');
        Route::delete('/', 'destroy')->middleware('can:admin')->name('ops.destroy');
    });
});

Route::get('api/v1/monitoring/cameras', [\App\Http\Controllers\MonitoringCameraController::class, 'index'])->middleware('throttle:60,1');
Route::get('api/v1/red-light/live/cameras', [RedlightLiveController::class, 'cameras']);
Route::prefix('api/v1/red-light/live')->middleware($operators)->controller(RedlightLiveController::class)->group(function () {
    Route::post('/', 'open')->middleware('throttle:12,1');
    Route::post('lines/{camera}', 'saveLine')->where('camera', '[A-Za-z0-9_-]{1,40}')->middleware('throttle:20,1');
    Route::get('{key}', 'frame')->where('key', '[a-f0-9]{32}');
    Route::post('{key}/arm', 'arm')->where('key', '[a-f0-9]{32}');
    Route::delete('{key}', 'stop')->where('key', '[a-f0-9]{32}');
});

Route::get('api/v1/red-light/health', [RedlightController::class, 'health'])->middleware('throttle:60,1');
Route::get('api/v1/red-light/samples/{camera}', [RedlightController::class, 'sample'])->where('camera', '[a-zA-Z0-9_-]+');
Route::prefix('api/v1/red-light')->middleware($operators)->controller(RedlightController::class)->group(function () {
    Route::get('events', 'events');
    Route::post('runs', 'store')->middleware('throttle:6,1');
    Route::get('runs/latest', 'latest');
    Route::get('runs/{run}', 'show')->whereUuid('run');
    Route::get('runs/{run}/evidence/{index}', 'evidence')->whereUuid('run')->whereNumber('index');
});

Route::prefix('api/v1/accident')->middleware($operators)->controller(\App\Http\Controllers\AccidentController::class)->group(function () {
    Route::get('events', 'events');
    Route::post('events/sample', 'storeSample')->middleware('throttle:30,1');
    Route::post('events/{event}/seen', 'seen')->where('event', '[a-f0-9]{64}');
});

Route::prefix('api/v1/accident/live')->middleware($operators)->controller(\App\Http\Controllers\AccidentLiveController::class)->group(function () {
    Route::get('/', 'status');
    Route::post('/', 'start')->middleware('throttle:10,1');
    Route::delete('/', 'stop');
});

Route::prefix('api/v1/flood')->middleware($operators)->controller(\App\Http\Controllers\FloodEventController::class)->group(function () {
    Route::get('events', 'events');
    Route::post('events/sample', 'storeSample')->middleware('throttle:30,1');
    Route::post('events/{event}/seen', 'seen')->where('event', '[a-f0-9]{64}');
});

Route::prefix('api/v1/flood/live')->middleware($operators)->controller(\App\Http\Controllers\FloodLiveController::class)->group(function () {
    Route::get('/', 'status');
    Route::post('/', 'start')->middleware('throttle:10,1');
    Route::delete('/', 'stop');
});

Route::prefix('api/v1/helmet/live')->middleware($operators)->controller(\App\Http\Controllers\HelmetLiveController::class)->group(function () {
    Route::get('/', 'status');
    Route::get('frame', 'frame');
    Route::post('/', 'start')->middleware('throttle:10,1');
    Route::delete('/', 'stop');
});

Route::prefix('api/v1/helmet')->controller(HelmetController::class)->group(function () use ($operators) {
    Route::get('health', 'health')->middleware('throttle:60,1');
    Route::get('sample', 'sample');
    Route::post('demo', 'demo')->middleware('throttle:6,1');
    Route::middleware($operators)->group(function () {
        Route::get('events', 'events');
        Route::post('runs', 'store')->middleware('throttle:12,1');
        Route::get('runs/latest', 'latest');
        Route::get('runs/{run}', 'show')->whereUuid('run');
        Route::get('runs/{run}/evidence', 'evidence')->whereUuid('run');
    });
});

// The dashboard used to be the site root, so /cctv was its address.
Route::redirect('/cctv', '/dashboard/cctv');
