<?php

namespace App\Http\Requests\Admin\Ecommerce;

class UpdateProductVariantInventoryRequest extends ProductVariantRequest
{
    public function rules(): array
    {
        return [
            'track_stock' => ['nullable', 'boolean'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
