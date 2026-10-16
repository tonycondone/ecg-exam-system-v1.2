<?php

namespace Database\Factories;

use App\Enums\QuestionStatus;
use App\Models\Directorate;
use App\Models\JobRole;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    protected $model = Question::class;

    public function definition(): array
    {
        // Directorate -> Job role -> Subject stay consistent: the job role is
        // created in the question's directorate and the subject under it.
        return [
            'directorate_id' => Directorate::factory(),
            'job_role_id' => fn (array $attributes) => JobRole::factory()
                ->create(['directorate_id' => $attributes['directorate_id']])->id,
            'subject_id' => fn (array $attributes) => Subject::factory()
                ->create(['job_role_id' => $attributes['job_role_id']])->id,
            'created_by' => User::factory(),
            'status' => QuestionStatus::Draft,
            'submitted_at' => null,
            'approved_at' => null,
            'rejected_at' => null,
        ];
    }

    /**
     * Create the question together with its first version and wire
     * `current_version_id` back to it, since the base definition() cannot
     * self-reference a version it hasn't created yet.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Question $question) {
            if ($question->current_version_id === null) {
                $version = QuestionVersionFactory::new()
                    ->state(['question_id' => $question->id, 'created_by' => $question->created_by])
                    ->create();

                $question->update(['current_version_id' => $version->id]);
            }
        });
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => QuestionStatus::Pending,
            'submitted_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => QuestionStatus::Approved,
            'submitted_at' => now()->subDay(),
            'approved_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => QuestionStatus::Rejected,
            'submitted_at' => now()->subDay(),
            'rejected_at' => now(),
        ]);
    }
}
