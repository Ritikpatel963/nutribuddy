<?php

namespace App\Http\Requests\Frontend\Account;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRefundPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'refund_payout_method' => strtolower(trim((string) $this->input('refund_payout_method', ''))),
            'refund_upi_id' => trim((string) $this->input('refund_upi_id', '')) ?: null,
            'refund_bank_account_name' => trim((string) $this->input('refund_bank_account_name', '')) ?: null,
            'refund_bank_name' => trim((string) $this->input('refund_bank_name', '')) ?: null,
            'refund_bank_account_number' => preg_replace('/\s+/', '', (string) $this->input('refund_bank_account_number', '')) ?: null,
            'refund_bank_ifsc' => strtoupper(trim((string) $this->input('refund_bank_ifsc', ''))) ?: null,
        ]);
    }

    public function rules(): array
    {
        $hasExistingAccount = filled($this->user()?->refund_bank_account_number);

        return [
            'refund_payout_method' => ['required', 'in:upi,bank'],
            'refund_upi_id' => [
                'nullable',
                'required_if:refund_payout_method,upi',
                'string',
                'max:120',
                'regex:/^[a-zA-Z0-9.\-_]{2,256}@[a-zA-Z0-9]{2,64}$/',
            ],
            'refund_bank_account_name' => ['nullable', 'required_if:refund_payout_method,bank', 'string', 'max:120'],
            'refund_bank_name' => ['nullable', 'required_if:refund_payout_method,bank', 'string', 'max:120'],
            'refund_bank_account_number' => [
                'nullable',
                ...($hasExistingAccount ? [] : ['required_if:refund_payout_method,bank']),
                'digits_between:9,18',
            ],
            'refund_bank_ifsc' => [
                'nullable',
                'required_if:refund_payout_method,bank',
                'string',
                'size:11',
                'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'refund_upi_id.regex' => 'Please enter a valid UPI ID (for example: name@okaxis or 9876543210@ybl).',
            'refund_bank_account_number.required_if' => 'Please enter your bank account number.',
            'refund_bank_account_number.digits_between' => 'Bank account number must be between 9 and 18 digits.',
            'refund_bank_ifsc.regex' => 'Please enter a valid 11-character IFSC code (for example: HDFC0001234).',
            'refund_bank_ifsc.size' => 'IFSC code must be exactly 11 characters.',
        ];
    }
}
