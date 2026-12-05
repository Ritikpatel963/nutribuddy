<?php

namespace App\Http\Requests\Frontend;

use Illuminate\Foundation\Http\FormRequest;

class StorePodcastQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_name' => ['nullable', 'string', 'max:100'],
            'child_age' => ['nullable', 'string', 'max:50'],
            'question' => ['required', 'string', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return [
            'question.required' => 'Please enter your question or topic of interest.',
        ];
    }
}
