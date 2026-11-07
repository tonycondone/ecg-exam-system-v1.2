<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'staff_id' => fake()->unique()->numerify('ECG-#####'),
            'email_verified_at' => now(),
            'password' => 'password',
            'role' => UserRole::Examiner,
            'directorate_id' => Directorate::factory(),
            'status' => 'active',
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function superadmin(): static
    {
        // IT admins never belong to a directorate.
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Superadmin,
            'directorate_id' => null,
        ]);
    }

    public function examiner(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Examiner,
            'directorate_id' => Directorate::factory(),
        ]);
    }

    public function invigilator(): static
    {
        // Invigilators work across every directorate.
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Invigilator,
            'directorate_id' => null,
        ]);
    }

    public function moderator(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Moderator,
            'directorate_id' => Directorate::factory(),
        ]);
    }
}
