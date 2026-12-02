<?php

namespace App\Http\Requests\Frontend;

use Illuminate\Foundation\Http\FormRequest;

class InitiateProductSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'exists:product_subscription_plans,id'],
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'use_new_address' => ['nullable', 'boolean'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'shipping_name' => ['required_without:address_id', 'nullable', 'string', 'max:120'],
            'shipping_phone' => ['required_without:address_id', 'nullable', 'string', 'max:20'],
            'shipping_address_line_1' => ['required_without:address_id', 'nullable', 'string', 'max:255'],
            'shipping_address_line_2' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['required_without:address_id', 'nullable', 'string', 'max:100'],
            'shipping_state' => ['required_without:address_id', 'nullable', 'string', 'max:100'],
            'shipping_postal_code' => ['required_without:address_id', 'nullable', 'string', 'regex:/^[0-9]{6}$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('use_new_address')) {
            $this->merge(['address_id' => null]);
        }
    }
}
