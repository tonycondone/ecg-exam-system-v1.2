<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reject', $this->route('question'));
    }

    public function rules(): array
    {
        return [
            // A rejection must always include actionable feedback for the author.
            'comment' => ['required', 'string', 'min:3'],
        ];
    }
}
