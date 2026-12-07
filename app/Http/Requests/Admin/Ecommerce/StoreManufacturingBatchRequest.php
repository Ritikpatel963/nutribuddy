<?php

namespace App\Http\Requests\Admin\Ecommerce;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreManufacturingBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage products') ?? false;
    }

    public function rules(): array
    {
        $isExisting = ! empty($this->input('existing_batch_id'));

        return [
            'existing_batch_id' => ['nullable', 'integer', 'exists:manufacturing_batches,id'],
            'append_existing' => ['nullable', 'boolean'],
            'batch_no' => [Rule::requiredIf(! $isExisting), 'nullable', 'string', 'max:100'],
            'mfg_date' => [Rule::requiredIf(! $isExisting), 'nullable', 'date', 'before_or_equal:today'],
            'default_expiry_date' => [Rule::requiredIf(! $isExisting), 'nullable', 'date', 'after:mfg_date'],
            'manufacturer_name' => [Rule::requiredIf(! $isExisting), 'nullable', 'string', 'max:191'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.qty_received' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.expiry_date' => ['required', 'date', ...(! $isExisting ? ['after:mfg_date'] : [])],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'batch_no.required' => 'Batch No. is required.',
            'mfg_date.required' => 'Manufacturing Date is required.',
            'mfg_date.before_or_equal' => 'Manufacturing Date cannot be in the future.',
            'default_expiry_date.required' => 'Default Expiry Date is required.',
            'default_expiry_date.after' => 'Expiry Date must be later than Manufacturing Date.',
            'manufacturer_name.required' => 'Manufacturer Name is required.',
            'items.required' => 'Add at least one product or variant to the batch.',
            'items.min' => 'Add at least one product or variant to the batch.',
            'items.*.product_id.required' => 'Product is required for every batch row.',
            'items.*.qty_received.required' => 'Quantity is required for every batch row.',
            'items.*.qty_received.min' => 'Quantity must be at least 1.',
            'items.*.expiry_date.required' => 'Expiry Date is required for every batch row.',
        ];
    }
}
