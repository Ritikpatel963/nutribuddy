<?php

namespace App\Http\Requests\Frontend;

use App\Services\Checkout\CodOtpService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutPlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('customer_email')) {
            $email = trim((string) $this->input('customer_email'));
            $this->merge(['customer_email' => $email !== '' ? $email : null]);
        }

        if ($this->has('customer_gstin')) {
            $gst = strtoupper(trim((string) $this->input('customer_gstin')));
            $this->merge(['customer_gstin' => $gst !== '' ? $gst : null]);
        }

        // Preserve backward compatibility with callers sending only `address_id` while
        // supporting billing-first checkout (`billing_address_id` + `shipping_same_as_billing`).
        $sameAsBilling = $this->has('shipping_same_as_billing')
            ? $this->boolean('shipping_same_as_billing')
            : (! $this->filled('billing_address_id') || ! $this->filled('address_id'));

        if ($this->filled('billing_address_id') && $sameAsBilling) {
            $this->merge([
                'shipping_same_as_billing' => true,
                'address_id' => $this->input('billing_address_id'),
            ]);
        } elseif ($this->filled('address_id') && ! $this->filled('billing_address_id')) {
            $this->merge([
                'shipping_same_as_billing' => true,
                'billing_address_id' => $this->input('address_id'),
            ]);
        } else {
            $this->merge(['shipping_same_as_billing' => $sameAsBilling]);
        }
    }

    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'exists:customer_addresses,id'],
            'billing_address_id' => ['required', 'integer', 'exists:customer_addresses,id'],
            'shipping_same_as_billing' => ['nullable', 'boolean'],
            'coupon_code' => ['nullable', 'string', 'max:100'],
            'coins_to_redeem' => ['nullable', 'integer', 'min:0'],
            'customer_note' => ['nullable', 'string', 'max:2000'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'payment_method' => ['required', 'in:cashfree,razorpay,cod'],
            'checkout_token' => ['nullable', 'string', 'max:120'],
            'cod_otp' => [
                Rule::requiredIf(fn () => $this->input('payment_method') === 'cod' && app(CodOtpService::class)->isEnabled()),
                'nullable',
                'string',
                'max:10',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'cod_otp.required' => 'Please enter the 6-digit verification code sent to your phone.',
            'customer_email.email' => 'Please enter a valid email address.',
            'customer_gstin.size' => 'Please enter a valid 15-character GSTIN (e.g. 24AAAAA0000A1Z5).',
            'customer_gstin.regex' => 'Please enter a valid 15-character GSTIN (e.g. 24AAAAA0000A1Z5).',
        ];
    }
}
