<?php

namespace Database\Factories;

use App\Models\JobRole;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    protected $model = Subject::class;

    public function definition(): array
    {
        return [
            'job_role_id' => JobRole::factory(),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'status' => 'active',
        ];
    }
}
