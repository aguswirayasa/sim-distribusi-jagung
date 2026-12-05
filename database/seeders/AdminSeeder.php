<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Creates (or updates) the owner's admin account.
 *
 *   SEED_ADMIN_PASSWORD=... php artisan db:seed --class=AdminSeeder
 *
 * The password only ever comes from the environment; it is never committed.
 * Run this before `php artisan config:cache`, or `env()` returns null.
 */
class AdminSeeder extends Seeder
{
    public const MIN_PASSWORD_LENGTH = 8;

    public function run(): void
    {
        $password = (string) env('SEED_ADMIN_PASSWORD', '');
        $email = (string) env('SEED_ADMIN_EMAIL', '') ?: 'admin@udprasetya.test';

        if ($password === '') {
            throw new RuntimeException('SEED_ADMIN_PASSWORD is empty. Set it in .env before running AdminSeeder.');
        }

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new RuntimeException('SEED_ADMIN_PASSWORD must be at least '.self::MIN_PASSWORD_LENGTH.' characters.');
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $user->name ?: 'Admin UD Prasetya',
            'password' => $password,
            'role' => Role::Admin,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $this->command?->info("Admin account ready: {$email}");
    }
}
