<?php

namespace App\Http\Requests\Admin\Ecommerce;

use Illuminate\Foundation\Http\FormRequest;

class AllocateOrderBatchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage orders') ?? false;
    }

    public function rules(): array
    {
        return [
            'allocations' => ['required', 'array'],
            'allocations.*' => ['array'],
            'allocations.*.*' => ['array'],
            'allocations.*.*.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }
}
