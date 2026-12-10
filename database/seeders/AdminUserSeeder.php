<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Creates the first admin from SEED_ADMIN_* in .env (only if no admin exists yet). */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', Role::Admin->value)->exists()) {
            return;
        }

        $user = new User;
        $user->forceFill([
            'name' => env('SEED_ADMIN_NAME', 'Shop Owner'),
            'email' => env('SEED_ADMIN_EMAIL', 'admin@laundry.test'),
            'password' => env('SEED_ADMIN_PASSWORD', 'ChangeMe-Now-123'),
            'role' => Role::Admin->value,
            'is_active' => true,
            'can_record_expenses' => true,
            'email_verified_at' => now(),
        ])->save();
    }
}
