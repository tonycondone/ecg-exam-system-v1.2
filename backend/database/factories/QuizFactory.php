<?php

namespace Database\Factories;

use App\Models\GeneratedSet;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A quiz opening tomorrow at 09:00 for two hours, one hour each.
 *
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    protected $model = Quiz::class;

    public function definition(): array
    {
        $opens = now()->addDay()->setTime(9, 0);

        return [
            'generated_set_id' => GeneratedSet::factory(),
            'job_role_id' => fn (array $attributes) => GeneratedSet::find($attributes['generated_set_id'])->job_role_id,
            'directorate_id' => fn (array $attributes) => GeneratedSet::find($attributes['generated_set_id'])->directorate_id,
            'created_by' => User::factory()->moderator(),
            'title' => fake()->jobTitle() . ' recruitment test',
            'instructions' => null,
            'duration_minutes' => 60,
            'opens_at' => $opens,
            'closes_at' => $opens->copy()->addHours(2),
            'pass_mark_percent' => Quiz::DEFAULT_PASS_MARK,
        ];
    }
}
