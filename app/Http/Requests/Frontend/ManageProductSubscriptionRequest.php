<?php

namespace App\Http\Requests\Frontend;

use App\Models\ProductSubscription;
use Illuminate\Foundation\Http\FormRequest;

class ManageProductSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $subscription = $this->route('subscription');
        if (! $subscription instanceof ProductSubscription || ! $this->user()) {
            return false;
        }

        return (int) $subscription->user_id === (int) $this->user()->id;
    }

    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
