<?php

namespace Database\Factories;

use App\Models\Directorate;
use App\Models\TrainingProgram;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingProgram>
 */
class TrainingProgramFactory extends Factory
{
    protected $model = TrainingProgram::class;

    public function definition(): array
    {
        return [
            'directorate_id' => Directorate::factory(),
            'name' => fake()->words(3, true) . ' Program',
            'description' => fake()->sentence(),
            'status' => 'active',
        ];
    }
}
