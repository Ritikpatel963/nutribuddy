<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Models\ProductSubscription;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductSubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $subscriptions = ProductSubscription::query()
            ->with(['user:id,name,email,phone', 'product:id,name,slug', 'variant:id,name', 'plan:id,duration_months,cashfree_plan_id'])
            ->withCount('orders')
            ->when($status !== '', fn ($q) => $q->where('status', strtoupper($status)))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('cf_sub_reference', 'like', "%{$search}%")
                        ->orWhere('cashfree_subscription_id', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.ecommerce.product-subscriptions.index', compact('subscriptions', 'status', 'search'));
    }

    public function show(ProductSubscription $productSubscription): View
    {
        $productSubscription->load([
            'user',
            'product.taxRate',
            'variant',
            'plan.freeGiftVariant.product',
            'orders' => fn ($q) => $q->with('items')->orderBy('subscription_cycle')->orderBy('id'),
        ]);

        return view('admin.ecommerce.product-subscriptions.show', [
            'subscription' => $productSubscription,
        ]);
    }
}
