<?php

namespace App\Http\Controllers\Admin\CRM;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CRM\CustomerRequest;
use App\Models\OrderReturn;
use App\Models\ProductReview;
use App\Models\User;
use App\Services\Checkout\StateCityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class CustomerController extends Controller
{
    use ResourceIndexFallbacks;

    public function index(Request $request)
    {
        $query = User::where('role', 'customer')->with('customerAddresses');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%");
            });
        }

        if ($request->filled('city')) {
            $query->whereHas('customerAddresses', function ($q) use ($request) {
                $q->where('city', 'like', '%'.$request->city.'%');
            });
        }

        if ($request->filled('state')) {
            $query->whereHas('customerAddresses', function ($q) use ($request) {
                $q->where('state', 'like', '%'.$request->state.'%');
            });
        }

        $customers = $query->orderBy('created_at', 'desc')->paginate(25)->withQueryString();

        return view('admin.crm.customers.index', compact('customers'));
    }

    /** Full customer profile: contact details, addresses, order history, spend, coins, subscriptions, reviews. */
    public function show(User $customer)
    {
        abort_unless($customer->role === 'customer', 404);

        $customer->load('customerAddresses');

        $orderAggregate = $customer->orders()
            ->selectRaw("
                COUNT(*) as orders_placed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as orders_cancelled,
                COALESCE(SUM(CASE WHEN status != 'cancelled' AND payment_status = 'paid' THEN grand_total ELSE 0 END), 0) as lifetime_spend,
                COALESCE(AVG(CASE WHEN status != 'cancelled' AND payment_status = 'paid' THEN grand_total ELSE NULL END), 0) as average_order,
                MIN(CASE WHEN status != 'cancelled' THEN COALESCE(placed_at, created_at) ELSE NULL END) as first_order_at,
                MAX(CASE WHEN status != 'cancelled' THEN COALESCE(placed_at, created_at) ELSE NULL END) as last_order_at
            ")
            ->first();

        $stats = [
            'orders_placed' => (int) ($orderAggregate->orders_placed ?? 0),
            'orders_cancelled' => (int) ($orderAggregate->orders_cancelled ?? 0),
            // Lifetime spend = paid orders that are not cancelled. Refunds are not subtracted.
            'lifetime_spend' => (float) ($orderAggregate->lifetime_spend ?? 0),
            'average_order' => (float) ($orderAggregate->average_order ?? 0),
            'first_order_at' => $orderAggregate?->first_order_at ? Carbon::parse($orderAggregate->first_order_at) : null,
            'last_order_at' => $orderAggregate?->last_order_at ? Carbon::parse($orderAggregate->last_order_at) : null,
            'returns' => OrderReturn::whereHas('order', fn ($q) => $q->where('user_id', $customer->id))->count(),
            'support_tickets' => $customer->supportTickets()->count(),
            'reviews' => ProductReview::where('user_id', $customer->id)->count(),
            'coins_earned' => (int) $customer->coinTransactions()->where('type', 'earned')->sum('amount'),
        ];

        $orders = $customer->orders()
            ->withCount('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $coinTransactions = $customer->coinTransactions()
            ->with('order:id,order_number')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $subscriptions = $customer->dietSubscriptions()
            ->with('subscriptionPlan:id,name')
            ->orderByDesc('id')
            ->get()
            ->each(function ($subscription) {
                // Same rule as DietSubscription::scopeUsable.
                $subscription->setAttribute('is_currently_active',
                    $subscription->status === 'active'
                    && in_array($subscription->payment_status, ['paid', 'free'], true)
                    && ($subscription->expires_at === null || $subscription->expires_at->isFuture())
                );
            });

        $reviews = ProductReview::where('user_id', $customer->id)
            ->with('product:id,name')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        // Addresses that were actually used for shipping, newest first, de-duplicated.
        $orderAddresses = $customer->orders()
            ->whereNotNull('shipping_address_line_1')
            ->orderByDesc('id')
            ->limit(25)
            ->get(['shipping_name', 'shipping_phone', 'shipping_address_line_1', 'shipping_address_line_2', 'shipping_city', 'shipping_state', 'shipping_postal_code'])
            ->unique(fn ($o) => strtolower(trim($o->shipping_address_line_1.'|'.$o->shipping_postal_code)))
            ->take(5);

        return view('admin.crm.customers.show', compact(
            'customer', 'stats', 'orders', 'coinTransactions', 'subscriptions', 'reviews', 'orderAddresses'
        ));
    }

    public function store(CustomerRequest $request)
    {
        $validated = $request->validated();

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => 'customer',
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->back()->with('success', 'Customer created successfully.');
    }

    public function update(CustomerRequest $request, User $customer)
    {
        $validated = $request->validated();

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $customer->update($data);

        return redirect()->back()->with('success', 'Customer updated successfully.');
    }

    public function destroy(User $customer)
    {
        if ($customer->role !== 'customer') {
            return redirect()->back()->with('error', 'Cannot delete admin users.');
        }

        $customer->delete();

        return redirect()->back()->with('success', 'Customer deleted successfully.');
    }

    public function getCities(Request $request, StateCityService $stateCityService)
    {
        $stateCode = $request->query('state');

        if (! $stateCode) {
            return response()->json(['cities' => []]);
        }

        $cities = $stateCityService->checkoutCitiesForState($stateCode);

        return response()->json(['cities' => $cities ?? []]);
    }
}
