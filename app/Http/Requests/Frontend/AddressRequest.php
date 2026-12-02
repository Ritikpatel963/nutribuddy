<?php

namespace App\Http\Requests\Frontend;

use Illuminate\Foundation\Http\FormRequest;

abstract class AddressRequest extends FormRequest
{
    public function rules(): array
    {
        $phoneRules = $this->boolean('checkout_phone')
            ? ['required', 'string', 'regex:/^[0-9]{12}$/']
            : ['required', 'string', 'max:15'];

        return [
            'label' => ['nullable', 'string', 'max:50'], 'full_name' => ['required', 'string', 'max:255'],
            'phone' => $phoneRules, 'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => ['required', 'string', 'max:255'], 'address_line_2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:255'], 'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'], 'postal_code' => ['required', 'string', 'max:10'],
            'country' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid 12-digit mobile number (numbers only).',
        ];
    }
}
