<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Directorate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    protected $model = Department::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'directorate_id' => Directorate::factory(),
            'name' => $name,
            'code' => Str::upper(Str::substr(Str::slug($name), 0, 8)) . fake()->numberBetween(1, 99),
            'description' => fake()->sentence(),
            'status' => 'active',
        ];
    }
}
