<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => Role::Employee->value,
            'is_active' => true,
            'can_record_expenses' => false,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role' => Role::Admin->value, 'can_record_expenses' => true]);
    }

    public function employee(): static
    {
        return $this->state(fn () => ['role' => Role::Employee->value]);
    }

    public function allowedExpenses(): static
    {
        return $this->state(fn () => ['can_record_expenses' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
