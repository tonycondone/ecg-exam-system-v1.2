<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreExamBlueprintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\ExamBlueprint::class);
    }

    public function rules(): array
    {
        return [
            'exam_id' => ['nullable', 'exists:exams,id'],
            'name' => ['required', 'string', 'max:255'],
            'directorate_id' => ['required', 'exists:directorates,id'],
            'total_questions' => ['required', 'integer', 'min:1'],
            'config' => ['required', 'array'],
            'config.subjects' => ['sometimes', 'array'],
            'config.subjects.*.subject_id' => ['required_with:config.subjects', 'exists:subjects,id'],
            'config.subjects.*.count' => ['required_with:config.subjects', 'integer', 'min:1'],
            'config.difficulty' => ['sometimes', 'array'],
            'config.difficulty.easy' => ['sometimes', 'integer', 'min:0'],
            'config.difficulty.medium' => ['sometimes', 'integer', 'min:0'],
            'config.difficulty.hard' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
