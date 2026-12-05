<?php

namespace App\Http\Requests\Admin\Ecommerce;

use Illuminate\Foundation\Http\FormRequest;

class UpdateManufacturingBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage products') ?? false;
    }

    public function rules(): array
    {
        return [
            'batch_no' => ['required', 'string', 'max:100'],
            'mfg_date' => ['required', 'date', 'before_or_equal:today'],
            'default_expiry_date' => ['required', 'date', 'after:mfg_date'],
            'manufacturer_name' => ['required', 'string', 'max:191'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
