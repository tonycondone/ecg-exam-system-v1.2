<?php

namespace App\Http\Requests;

use App\Models\Quiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Creating or editing a quiz (the whole form each time). The job role and the
 * question set must be the moderator's own directorate's, and the set must
 * have been drawn for that job role. Once a candidate has started, the paper,
 * timing and pass mark can no longer change (checked in after()).
 */
class QuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quiz = $this->route('quiz');

        return $quiz instanceof Quiz
            ? $this->user()->can('update', $quiz)
            : $this->user()->can('create', Quiz::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('pass_mark_percent') === null || $this->input('pass_mark_percent') === '') {
            $this->merge(['pass_mark_percent' => Quiz::DEFAULT_PASS_MARK]);
        }
    }

    public function rules(): array
    {
        $directorate = $this->user()->directorate_id;
        $creating = ! $this->route('quiz') instanceof Quiz;

        return [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'job_role_id' => ['required', 'integer', Rule::exists('job_roles', 'id')->where('directorate_id', $directorate)],
            'generated_set_id' => [
                'required',
                'integer',
                Rule::exists('generated_sets', 'id')
                    ->where('directorate_id', $directorate)
                    ->where('job_role_id', (int) $this->input('job_role_id')),
            ],
            'opens_at' => ['required', 'date'],
            'closes_at' => array_values(array_filter([
                'required',
                'date',
                'after:opens_at',
                $creating ? 'after:now' : null,
            ])),
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:' . Quiz::MAX_DURATION_MINUTES],
            'pass_mark_percent' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'job_role_id.exists' => 'Choose a job role from your directorate.',
            'generated_set_id.required' => 'Choose a question set.',
            'generated_set_id.exists' => 'Choose a question set drawn for this job role.',
            'closes_at.after' => 'The closing time must be after the opening time.',
            'duration_minutes.max' => 'The time allowed can be at most ' . Quiz::MAX_DURATION_MINUTES . ' minutes.',
            'pass_mark_percent.min' => 'The pass mark must be between 1 and 100.',
            'pass_mark_percent.max' => 'The pass mark must be between 1 and 100.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // "after:now" covers creating; this message reads better.
                try {
                    $opens = Carbon::parse($this->input('opens_at'));
                    $closes = Carbon::parse($this->input('closes_at'));
                } catch (Throwable) {
                    return;
                }

                $window = (int) $opens->diffInMinutes($closes);
                if ((int) $this->input('duration_minutes') > $window) {
                    $validator->errors()->add(
                        'duration_minutes',
                        "The quiz is only open for {$window} minutes, so the time allowed can't be longer.",
                    );
                }

                $quiz = $this->route('quiz');
                if ($quiz instanceof Quiz && $quiz->hasStarted()) {
                    foreach (['job_role_id' => 'job role', 'generated_set_id' => 'question set', 'duration_minutes' => 'time allowed', 'pass_mark_percent' => 'pass mark'] as $field => $label) {
                        if ((int) $this->input($field) !== (int) $quiz->{$field}) {
                            $validator->errors()->add($field, "Candidates have already started, so the {$label} can't change.");
                        }
                    }
                }
            },
        ];
    }
}
