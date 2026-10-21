<?php

namespace App\Http\Requests;

use App\Enums\QuestionType;
use App\Services\QuestionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('question'));
    }

    public function rules(): array
    {
        return [
            'question_text' => ['required', 'string', function ($attribute, $value, $fail) {
                $question = $this->route('question');
                $duplicate = app(QuestionService::class)->duplicateOf($question->job_role_id, (string) $value, $question->id);
                if ($duplicate) {
                    $fail(QuestionService::duplicateMessage($duplicate, $this->user()));
                }
            }],
            'question_type' => ['required', Rule::in(QuestionType::creatable())],
            'options' => ['nullable', 'array', 'required_if:question_type,mcq'],
            'options.*.key' => ['required_with:options', 'string'],
            'options.*.text' => ['required_with:options', 'string'],
            'correct_answer' => ['nullable', 'string'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'explanation' => ['nullable', 'string'],
        ];
    }
}
