<?php

namespace App\Http\Requests;

use App\Models\JobRole;
use App\Models\Quiz;
use App\Services\QuestionSetService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Throwable;

/** Creating or editing a quiz: the job role's bank determines how many
 *      questions we can draw. The form still stores draw_counts, but the
 *      old parity/purity rules are gone, so any mix the bank supports is
 *      allowed - even 100% of one difficulty if that's all that's approved.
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
        if (! $this->filled('question_mode')) {
            $this->merge(['question_mode' => Quiz::MODE_SET]);
        }
        // Only the fields of the chosen mode are kept.
        if ($this->input('question_mode') === Quiz::MODE_RANDOM) {
            $this->merge(['generated_set_id' => null]);
        } else {
            $this->merge(['draw_counts' => null, 'subject_id' => null]);
        }
    }

    public function rules(): array
    {
        $directorate = $this->user()->directorate_id;
        $creating = ! $this->route('quiz') instanceof Quiz;
        $random = $this->input('question_mode') === Quiz::MODE_RANDOM;

        return [
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'job_role_id' => ['required', 'integer', Rule::exists('job_roles', 'id')->where('directorate_id', $directorate)],
            'question_mode' => ['required', Rule::in([Quiz::MODE_SET, Quiz::MODE_RANDOM])],
            'generated_set_id' => $random ? ['nullable'] : [
                'required',
                'integer',
                Rule::exists('generated_sets', 'id')
                    ->where('directorate_id', $directorate)
                    ->where('job_role_id', (int) $this->input('job_role_id')),
            ],

            'subject_id' => $random
                ? ['nullable', 'integer', Rule::exists('subjects', 'id')->where('job_role_id', (int) $this->input('job_role_id'))]
                : ['nullable'],
            'draw_counts' => $random ? ['required', 'array:easy,medium,hard'] : ['nullable'],
            'draw_counts.easy' => $random ? ['required', 'integer', 'min:1', 'max:' . QuestionSetService::MAX_QUESTIONS] : [],
            'draw_counts.medium' => $random ? ['required', 'integer', 'min:1', 'max:' . QuestionSetService::MAX_QUESTIONS] : [],
            'draw_counts.hard' => $random ? ['required', 'integer', 'min:1', 'max:' . QuestionSetService::MAX_QUESTIONS] : [],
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
            'subject_id.exists' => 'Choose a subject of this job role.',
            'closes_at.after' => 'The closing time must be after the opening time.',
            'duration_minutes.max' => 'The time allowed can be at most ' . Quiz::MAX_DURATION_MINUTES . ' minutes.',
            'pass_mark_percent.min' => 'The pass mark must be between 1 and 100.',
            'pass_mark_percent.max' => 'The pass mark must be between 1 and 100.',
        ];
    }

    /** @return array<int, callable> */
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
                $started = $quiz instanceof Quiz && $quiz->hasStarted();

                if ($this->input('question_mode') === Quiz::MODE_RANDOM && ! $started) {
                    $this->checkDrawCounts($validator);
                }

                if ($started) {
                    $fixed = [
                        'job_role_id' => 'job role',
                        'question_mode' => 'way questions are chosen',
                        'generated_set_id' => 'question set',
                        'subject_id' => 'subject',
                        'duration_minutes' => 'time allowed',
                        'pass_mark_percent' => 'pass mark',
                    ];
                    foreach ($fixed as $field => $label) {
                        if ((string) $this->input($field) !== (string) $quiz->{$field}) {
                            $validator->errors()->add($field, "Candidates have already started, so the {$label} can't change.");
                        }
                    }
                    if ($quiz->isRandom() && array_map('intval', (array) $this->input('draw_counts')) != array_map('intval', $quiz->draw_counts ?? [])) {
                        $validator->errors()->add('draw_counts', "Candidates have already started, so the number of questions can't change.");
                    }
                }
            },
        ];
    }

    /** Random papers are created from a single question pool chosen by the
     *      moderator. draw_counts is no longer a difficulty mix; it is now a
     *      single global pool size, so the bank's difficulty field becomes an
     *      admin-only catalogue attribute instead of something the quiz form
     *      distributes across a paper.
     */
    private function checkDrawCounts($validator): void
    {
        $counts = array_map('intval', (array) $this->input('draw_counts'));
        $pool = $counts['easy'] + $counts['medium'] + $counts['hard'];

        if ($pool < 1) {
            $validator->errors()->add('draw_counts', 'Ask for at least one question.');
            return;
        }
        if ($pool > QuestionSetService::MAX_QUESTIONS) {
            $validator->errors()->add('draw_counts', 'A pool can have at most ' . QuestionSetService::MAX_QUESTIONS . ' questions.');
            return;
        }

        // Still keep the three legacy keys visible to the form, but only the
        // total is meaningful for a single-pool random paper.
        if ($counts['easy'] <= 0 && $counts['medium'] <= 0 && $counts['hard'] <= 0) {
            $validator->errors()->add('draw_counts', 'Ask for at least one question.');
        }
    }

    /** Kept so callers can keep requesting a difficulty-aware paper without
     *      the form rejecting a single-pool quiz; the bank still decides what
     *      the pool contains.
     */
    private function ensureMixed($validator): void
    {
        // No-op: difficulty mix is no longer a quiz-form concern.
    }
}
