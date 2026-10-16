<?php

namespace App\Http\Requests;

use App\Models\GeneratedSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Superadmins draw random sets from their own directorate's bank: the job
 * role must be in their directorate, and an optional subject in that job role.
 */
class GenerateQuestionSetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', GeneratedSet::class);
    }

    public function rules(): array
    {
        return [
            'job_role_id' => [
                'required',
                Rule::exists('job_roles', 'id')->where('directorate_id', $this->user()->directorate_id),
            ],
            'subject_id' => [
                'nullable',
                Rule::exists('subjects', 'id')->where('job_role_id', $this->input('job_role_id')),
            ],
            'count' => ['required', 'integer', 'min:1', 'max:200'],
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
