<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Models\User;
use Database\Seeders\UrbanDemoSeeder;

Artisan::command('urban:demo', function () {
    (new UrbanDemoSeeder())->run();
    $this->info('Synthetic urban demo loaded. No existing readings or forecasts were overwritten.');
})->purpose('Load additive synthetic urban demo data');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('airscope:operator {email} {--name=} {--role=operator}', function () {
    $data = ['email' => Str::lower(trim($this->argument('email'))), 'name' => trim($this->option('name') ?? ''),
        'role' => $this->option('role')];
    $check = Validator::make($data, ['email' => 'required|email|max:255|unique:users,email',
        'name' => 'required|string|max:100', 'role' => ['required', \Illuminate\Validation\Rule::in(User::INTERNAL_ROLES)]]);
    if ($check->fails()) {
        $this->error('Kiểm tra email (không trùng), --name và --role=operator hoặc admin.');
        return 1;
    }
    $password = $this->secret('Mật khẩu nội bộ (ít nhất 12 ký tự, không hiển thị)');
    if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72
        || $password !== $this->secret('Nhập lại mật khẩu')) {
        $this->error('Mật khẩu không hợp lệ hoặc không khớp. Không tạo tài khoản.');
        return 1;
    }
    (new User())->forceFill([...$data, 'password' => $password, 'is_active' => true])->save();
    $this->info('Đã tạo tài khoản nội bộ. Mở /dang-nhap để đăng nhập.');
    return 0;
})->purpose('Create an internal AirScope account without a public registration endpoint');
