<?php

namespace App\Http\Requests\Api\Webhooks;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class VerifyRazorpayPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $orderId = $this->input('order_id');
        if (! $orderId) {
            return true;
        }

        $order = Order::find($orderId);
        if (! $order) {
            return true;
        }

        return (int) $order->user_id === (int) $user->id;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'exists:orders,id'],
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ];
    }
}
