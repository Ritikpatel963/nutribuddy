<?php

namespace App\Http\Requests\Api\Webhooks;

use App\Models\CheckoutIntent;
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

        if ($intentUuid = $this->input('intent_uuid')) {
            $intent = CheckoutIntent::where('uuid', $intentUuid)->first();
            if ($intent) {
                return (int) $intent->user_id === (int) $user->id;
            }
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
            'order_id' => ['required_without:intent_uuid', 'nullable', 'exists:orders,id'],
            'intent_uuid' => ['required_without:order_id', 'nullable', 'string', 'exists:checkout_intents,uuid'],
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ];
    }
}
