<?php

namespace App\Http\Requests\Admin\Ecommerce;

use App\Models\TaxRate;
use Illuminate\Validation\Rule;

class TaxRateRequest extends AdminProductResourceRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }

    public function rules(): array
    {
        $taxRate = $this->route('tax_rate') ?? $this->route('taxRate');
        $taxRateId = $taxRate instanceof TaxRate ? $taxRate->id : (is_numeric($taxRate) ? (int) $taxRate : null);

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', Rule::unique('tax_rates', 'code')->ignore($taxRateId)],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'show_in_checkout' => ['nullable', 'boolean'],
        ];
    }
}
