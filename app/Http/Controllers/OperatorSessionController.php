<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OperatorSessionController extends Controller
{
    public function create(Request $request)
    {
        return $request->user()?->canOperate()
            ? redirect()->route('ops.events')
            : response()->view('operations.login')->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $input = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:1024']);
        if (! Auth::attempt([
            'email' => Str::lower($input['email']), 'password' => $input['password'], 'is_active' => true,
            fn ($query) => $query->whereIn('role', User::INTERNAL_ROLES),
        ])) {
            throw ValidationException::withMessages(['email' => 'Tài khoản hoặc mật khẩu không hợp lệ.']);
        }
        $request->session()->regenerate();
        return redirect()->intended(route('ops.events'));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }
}
