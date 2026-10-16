<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\Question::class);
    }

    public function messages(): array
    {
        return [
            'directorate_id.in' => 'You can only write questions for your own directorate.',
            'job_role_id.exists' => 'Choose a job role from the selected directorate.',
            'subject_id.exists' => 'Choose a subject from the selected job role.',
        ];
    }

    public function rules(): array
    {
        return [
            // Directorate -> Job role -> Subject: each must sit inside the one
            // before it, so a question can't be filed under another
            // directorate's job role or another job role's subject.
            // Authors write only for their own directorate.
            'directorate_id' => ['required', Rule::in([$this->user()->directorate_id])],
            'job_role_id' => [
                'required',
                Rule::exists('job_roles', 'id')->where('directorate_id', $this->input('directorate_id')),
            ],
            'subject_id' => [
                'required',
                Rule::exists('subjects', 'id')->where('job_role_id', $this->input('job_role_id')),
            ],
            'question_text' => ['required', 'string'],
            'question_type' => ['required', 'in:mcq,true_false,essay'],
            'options' => ['nullable', 'array', 'required_if:question_type,mcq'],
            'options.*.key' => ['required_with:options', 'string'],
            'options.*.text' => ['required_with:options', 'string'],
            'correct_answer' => ['nullable', 'string'],
            'marks' => ['required', 'integer', 'min:1'],
            'difficulty' => ['required', 'in:easy,medium,hard'],
            'explanation' => ['nullable', 'string'],
        ];
    }
}
