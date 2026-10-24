<?php

use App\Http\Controllers\LandingController;
use Illuminate\Support\Facades\Route;

// Home page: the WebGL landing built from resources/landing.
Route::get('/', LandingController::class);

// The dashboard (Vue). Its views are hash routes on /dashboard; CCTV has a path of its own.
Route::view('/dashboard', 'app');
Route::view('/dashboard/cctv', 'app');

// The dashboard used to be the site root, so /cctv was its address.
Route::redirect('/cctv', '/dashboard/cctv');
