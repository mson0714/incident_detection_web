<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The one fixed admin account, so every local copy can log in after `php artisan db:seed`.
 * For local runs and the demo only: change the password on any machine that is reachable from outside.
 * Operators sign up themselves at /dang-ky.
 */
class AdminUserSeeder extends Seeder
{
    public const EMAIL = 'admin@airscope.local';
    public const PASSWORD = 'Airscope@2026';

    public function run(): void
    {
        $admin = User::firstOrNew(['email' => self::EMAIL]);
        $admin->fill(['name' => 'Quản trị Airscope', 'password' => self::PASSWORD]);
        $admin->forceFill(['role' => 'admin', 'is_active' => true])->save();
    }
}
