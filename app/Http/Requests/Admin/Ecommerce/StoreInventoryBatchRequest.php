<?php

namespace App\Http\Requests\Admin\Ecommerce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage products') ?? false;
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where(
                    fn ($q) => $q->where('product_id', (int) $this->input('product_id'))
                ),
            ],
            'batch_no' => ['required', 'string', 'max:100'],
            'mfg_date' => ['required', 'date', 'before_or_equal:today'],
            'expiry_date' => ['required', 'date', 'after:mfg_date'],
            'manufacturer_name' => ['required', 'string', 'max:191'],
            'qty_received' => ['required', 'integer', 'min:1', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'batch_no.required' => 'Batch No. is required.',
            'mfg_date.required' => 'Manufacturing Date is required.',
            'mfg_date.before_or_equal' => 'Manufacturing Date cannot be in the future.',
            'expiry_date.required' => 'Expiry Date is required.',
            'expiry_date.after' => 'Expiry Date must be later than the Manufacturing Date.',
            'manufacturer_name.required' => 'Manufacturer Name is required.',
            'qty_received.required' => 'Batch Quantity is required.',
        ];
    }
}
