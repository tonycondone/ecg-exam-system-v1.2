<?php

namespace Database\Factories;

use App\Models\Subject;
use App\Models\TrainingProgram;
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
            'training_program_id' => TrainingProgram::factory(),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'status' => 'active',
        ];
    }
}
