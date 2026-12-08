<?php

namespace App\Http\Requests\Admin\Ecommerce;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class ProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage products') ?? false;
    }

    protected function variantRules(?ProductVariant $variant = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255', Rule::unique('product_variants', 'sku')->ignore($variant?->id)],
            'attributes' => ['nullable', 'json'], 'price' => ['required', 'numeric', 'min:0'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0'], 'cost_price' => ['nullable', 'numeric', 'min:0'],
            'bottom_price' => ['nullable', 'numeric', 'min:0'],
            'position' => ['nullable', 'integer', 'min:0'], 'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $bottomRaw = $this->input('bottom_price');
            $priceRaw = $this->input('price');
            if ($bottomRaw === null || $bottomRaw === '' || ! is_numeric($bottomRaw) || ! is_numeric($priceRaw)) {
                return;
            }

            $variant = $this->route('variant');
            $product = $variant instanceof ProductVariant
                ? $variant->product()->with('taxRate')->first()
                : Product::with('taxRate')->find($this->input('product_id'));

            $taxRate = (float) ($product?->taxRate?->rate ?? 0);
            $maxInclGst = round((float) $priceRaw * (1 + ($taxRate / 100)), 2);

            if ((float) $bottomRaw > $maxInclGst) {
                $validator->errors()->add(
                    'bottom_price',
                    'Bottom price (Incl. GST) cannot exceed the selling price inclusive of GST (₹'.number_format($maxInclGst, 2).').'
                );
            }
        });
    }
}
