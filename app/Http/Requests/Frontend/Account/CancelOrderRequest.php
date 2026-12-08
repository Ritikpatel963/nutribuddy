<?php

namespace App\Http\Requests\Frontend\Account;

use App\Models\Order;
use App\Support\OrderFlow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && (int) $order->user_id === (int) $this->user()?->id;
    }

    public function rules(): array
    {
        $requireReason = $this->boolean('cancel_form_rendered') || $this->has('reason');

        return [
            'cancel_form_rendered' => ['nullable', 'boolean'],
            'reason' => $requireReason
                ? ['required', 'string', 'max:255', Rule::in(OrderFlow::CANCEL_REASONS)]
                : ['nullable', 'string', 'max:255'],
            'comments' => ['nullable', 'string', 'max:1000', 'required_if:reason,Other'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Please select a reason for cancelling your order.',
            'reason.in' => 'Please choose a valid cancellation reason.',
            'comments.required_if' => 'Please provide brief details when selecting "Other".',
        ];
    }
}
