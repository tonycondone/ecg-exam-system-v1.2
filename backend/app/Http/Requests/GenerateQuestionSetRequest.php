<?php

namespace App\Http\Requests;

use App\Models\GeneratedSet;
use App\Services\QuestionSetService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Superadmins draw random sets from their own directorate's bank: the job
 * role must be in their directorate, an optional subject in that job role,
 * and how many questions of each difficulty, e.g. 30 easy, 15 medium, 5 hard.
 */
class GenerateQuestionSetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', GeneratedSet::class);
    }

    public function rules(): array
    {
        $max = QuestionSetService::MAX_QUESTIONS;

        return [
            'job_role_id' => [
                'required',
                Rule::exists('job_roles', 'id')->where('directorate_id', $this->user()->directorate_id),
            ],
            'subject_id' => [
                'nullable',
                Rule::exists('subjects', 'id')->where('job_role_id', $this->input('job_role_id')),
            ],
            'counts' => ['required', 'array:easy,medium,hard'],
            'counts.easy' => ['nullable', 'integer', 'min:0', "max:{$max}"],
            'counts.medium' => ['nullable', 'integer', 'min:0', "max:{$max}"],
            'counts.hard' => ['nullable', 'integer', 'min:0', "max:{$max}"],
        ];
    }

    /**
     * The whole set must have at least one question, and not too many.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $total = array_sum(array_map('intval', (array) $this->input('counts', [])));
                if ($total < 1) {
                    $validator->errors()->add('counts', 'Ask for at least one question.');
                } elseif ($total > QuestionSetService::MAX_QUESTIONS) {
                    $validator->errors()->add('counts', 'A set can have at most ' . QuestionSetService::MAX_QUESTIONS . ' questions.');
                }
            },
        ];
    }

    /**
     * @return array{easy: int, medium: int, hard: int}
     */
    public function counts(): array
    {
        $counts = (array) $this->validated('counts');

        return [
            'easy' => (int) ($counts['easy'] ?? 0),
            'medium' => (int) ($counts['medium'] ?? 0),
            'hard' => (int) ($counts['hard'] ?? 0),
        ];
    }

    public function messages(): array
    {
        return [
            'job_role_id.exists' => 'Choose a job role from your directorate.',
            'subject_id.exists' => 'Choose a subject from the selected job role.',
        ];
    }
}
