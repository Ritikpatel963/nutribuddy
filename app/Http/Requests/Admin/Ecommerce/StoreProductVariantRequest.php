<?php

namespace App\Http\Requests\Admin\Ecommerce;

class StoreProductVariantRequest extends ProductVariantRequest
{
    public function rules(): array
    {
        return $this->variantRules() + [
            'product_id' => ['required', 'exists:products,id'],
            'track_stock' => ['nullable', 'boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
