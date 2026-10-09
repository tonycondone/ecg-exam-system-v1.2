<?php

namespace Database\Factories;

use App\Enums\Difficulty;
use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuestionVersion>
 */
class QuestionVersionFactory extends Factory
{
    protected $model = QuestionVersion::class;

    public function definition(): array
    {
        return [
            'question_id' => Question::factory(),
            'version_number' => 1,
            'question_text' => fake()->sentence() . '?',
            'question_type' => QuestionType::Mcq,
            'options' => [
                ['key' => 'A', 'text' => fake()->word()],
                ['key' => 'B', 'text' => fake()->word()],
                ['key' => 'C', 'text' => fake()->word()],
                ['key' => 'D', 'text' => fake()->word()],
            ],
            'correct_answer' => 'A',
            'marks' => fake()->numberBetween(1, 5),
            'difficulty' => fake()->randomElement(Difficulty::cases()),
            'explanation' => fake()->sentence(),
            'created_by' => User::factory(),
        ];
    }
}
