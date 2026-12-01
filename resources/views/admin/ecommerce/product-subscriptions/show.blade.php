@extends('layouts.admin')
@php
    $title = 'Subscription Details';
    $subTitle = 'Ecommerce / Product Subscriptions';
@endphp

@section('content')
    @php
    $addr = $subscription->shipping_address ?: [];
@endphp
    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0">{{ $subscription->cf_sub_reference }}</h5>
                <small class="text-secondary-light">Cashfree ID: {{ $subscription->cashfree_subscription_id ?: 'N/A' }} &middot; Plan: <code>{{ $subscription->cashfree_plan_id ?: 'N/A' }}</code></small>
            </div>
            <a href="{{ route('admin.ecommerce.product-subscriptions.index') }}" class="btn btn-sm btn-outline-secondary">Back</a>
        </div>
        <div class="card-body p-24">
            <div class="row g-3 mb-24">
                <div class="col-md-4">
                    <div class="p-3 border rounded">
                        <div class="text-xs text-secondary-light">Subscriber</div>
                        <strong>{{ $subscription->user?->name }}</strong>
                        <div class="text-sm">{{ $subscription->user?->phone }} &middot; {{ $subscription->user?->email ?: 'No email' }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 border rounded">
                        <div class="text-xs text-secondary-light">Schedule &amp; Status</div>
                        <strong>{{ strtoupper((string) $subscription->status) }} ({{ $subscription->cycles_completed }}/{{ $subscription->max_cycles }} mo)</strong>
                        <div class="text-sm">Next Debit: {{ $subscription->next_billing_at ? $subscription->next_billing_at->format('d M Y H:i') : '—' }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 border rounded">
                        <div class="text-xs text-secondary-light">Shipping Address</div>
                        <strong>{{ $addr['name'] ?? '' }}</strong>
                        <div class="text-sm">{{ $addr['city'] ?? '' }}, {{ $addr['state'] ?? '' }} - {{ $addr['postal_code'] ?? '' }}</div>
                    </div>
                </div>
            </div>

            <h6 class="mb-3">Generated Cycle Orders &amp; Tax Invoices</h6>
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Cycle</th>
                            <th>Order #</th>
                            <th>Invoice #</th>
                            <th>Taxable (INR)</th>
                            <th>GST (INR)</th>
                            <th>Grand Total (INR)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($subscription->orders as $cycleOrder)
                            <tr>
                                <td>Cycle #{{ $cycleOrder->subscription_cycle ?: $loop->iteration }}</td>
                                <td>#{{ $cycleOrder->order_number }}</td>
                                <td>{{ $cycleOrder->invoice_number ?: ('INV-' . $cycleOrder->order_number) }}</td>
                                <td>{{ number_format((float) $cycleOrder->subtotal, 2) }}</td>
                                <td>{{ number_format((float) $cycleOrder->tax_total, 2) }}</td>
                                <td><strong>{{ number_format((float) $cycleOrder->grand_total, 2) }}</strong></td>
                                <td>
                                    <a href="{{ route('admin.ecommerce.orders.show', $cycleOrder) }}" class="btn btn-sm btn-outline-primary">Order</a>
                                    <a href="{{ route('admin.ecommerce.orders.invoice-download', $cycleOrder) }}" class="btn btn-sm btn-outline-secondary">PDF</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-3 text-secondary-light">No cycle orders generated yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
