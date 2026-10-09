<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateQuestionSetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()->role->value, ['admin', 'superadmin'], true);
    }

    public function rules(): array
    {
        return [
            'job_role_id' => ['required', 'exists:job_roles,id'],
            'count' => ['required', 'integer', 'min:1', 'max:200'],
        ];
    }
}
