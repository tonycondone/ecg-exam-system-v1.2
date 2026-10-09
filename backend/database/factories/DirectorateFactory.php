<?php

namespace Database\Factories;

use App\Models\Directorate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Directorate>
 */
class DirectorateFactory extends Factory
{
    protected $model = Directorate::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company() . ' Directorate',
            'description' => fake()->sentence(),
            'status' => 'active',
        ];
    }
}
