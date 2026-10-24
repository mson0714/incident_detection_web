<?php

namespace App\Http\Controllers;

class LandingController extends Controller
{
    /**
     * The home page is a static file built from resources/landing into
     * public/landing. Without it the dashboard still works, so send the visitor
     * there rather than failing.
     */
    public function __invoke()
    {
        $page = public_path('landing/index.html');

        if (! is_file($page)) {
            return redirect('/dashboard');
        }

        return response()->file($page, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
