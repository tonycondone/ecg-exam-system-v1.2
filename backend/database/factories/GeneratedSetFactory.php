<?php

namespace Database\Factories;

use App\Models\GeneratedSet;
use App\Models\JobRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An empty drawn set (no questions): enough for quiz tests. Real sets come
 * from QuestionSetService::generate().
 *
 * @extends Factory<GeneratedSet>
 */
class GeneratedSetFactory extends Factory
{
    protected $model = GeneratedSet::class;

    public function definition(): array
    {
        return [
            'job_role_id' => JobRole::factory(),
            'directorate_id' => fn (array $attributes) => JobRole::find($attributes['job_role_id'])->directorate_id,
            'generated_by' => User::factory()->moderator(),
            'question_count' => 0,
            'generated_at' => now(),
        ];
    }
}
