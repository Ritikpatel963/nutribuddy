<?php

namespace App\Http\Requests\Admin\Administration;

use App\Models\PodcastLead;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePodcastLeadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage administration') ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(PodcastLead::STATUSES))],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
