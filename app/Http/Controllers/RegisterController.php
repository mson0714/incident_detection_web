<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Self sign-up. A new account is always an operator (review and annotate, no delete); admin accounts come only from
 * the seeder (database/seeders/AdminUserSeeder.php), never from this form.
 */
class RegisterController extends Controller
{
    public function create(Request $request)
    {
        return $request->user()?->canOperate()
            ? redirect()->route('ops.events')
            : response()->view('operations.register')->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $input = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'confirmed', 'max:1024', Password::min(8)],
        ], [
            'name.max' => 'Họ tên không được vượt quá 120 ký tự.',
            'email.unique' => 'Email này đã có tài khoản.',
            'password.confirmed' => 'Mật khẩu nhập lại không khớp.',
            'password.min' => 'Mật khẩu cần ít nhất 8 ký tự.',
        ]);
        $user = User::create(['name' => trim($input['name']), 'email' => $input['email'], 'password' => $input['password']]);
        $user->forceFill(['role' => 'operator', 'is_active' => true])->save();
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('ops.events')->with('success', 'Đã tạo tài khoản người vận hành.');
    }
}
