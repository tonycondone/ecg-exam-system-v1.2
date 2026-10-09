<?php

namespace Database\Factories;

use App\Models\Directorate;
use App\Models\JobRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobRole>
 */
class JobRoleFactory extends Factory
{
    protected $model = JobRole::class;

    public function definition(): array
    {
        return [
            'directorate_id' => Directorate::factory(),
            'name' => fake()->jobTitle(),
            'description' => fake()->sentence(),
            'status' => 'active',
        ];
    }
}
