@extends('layouts.admin')
@php
    $title = 'Product Subscriptions';
    $subTitle = 'Ecommerce / AutoPay Subscriptions';
@endphp

@section('content')
    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0">Product AutoPay Subscriptions</h5>
            <form method="GET" class="d-flex flex-wrap gap-2">
                <input type="text" name="search" value="{{ $search }}" placeholder="Ref, Cashfree ID, Customer..." class="form-control form-control-sm" style="width:220px;">
                <select name="status" class="form-select form-select-sm" style="width:160px;">
                    <option value="">All Statuses</option>
                    @foreach (['ACTIVE', 'PAUSED', 'PENDING', 'BANK_APPROVAL_PENDING', 'COMPLETED', 'CANCELLED', 'FAILED'] as $st)
                        <option value="{{ $st }}" @selected(strtoupper((string) $status) === $st)>{{ $st }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-primary-600">Filter</button>
            </form>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Customer</th>
                            <th>Product &amp; Variant</th>
                            <th>Cashfree Plan ID</th>
                            <th>Cycles</th>
                            <th>Next Debit</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($subscriptions as $sub)
                            <tr>
                                <td>
                                    <strong>{{ $sub->cf_sub_reference }}</strong>
                                    @if ($sub->cashfree_subscription_id)
                                        <div class="text-xs text-secondary-light">{{ $sub->cashfree_subscription_id }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $sub->user?->name ?? 'N/A' }}</div>
                                    <div class="text-xs text-secondary-light">{{ $sub->user?->phone ?: $sub->user?->email }}</div>
                                </td>
                                <td>
                                    <div>{{ $sub->product?->name ?? 'Product' }}</div>
                                    <div class="text-xs text-secondary-light">{{ $sub->variant?->name ?: 'Standard' }}</div>
                                </td>
                                <td><code>{{ $sub->cashfree_plan_id ?: ($sub->plan?->cashfree_plan_id ?? 'N/A') }}</code></td>
                                <td>{{ $sub->cycles_completed }} / {{ $sub->max_cycles }} mo</td>
                                <td>{{ $sub->next_billing_at ? $sub->next_billing_at->format('d M Y') : '—' }}</td>
                                <td><span class="badge bg-primary-50 text-primary-600">{{ strtoupper((string) $sub->status) }}</span></td>
                                <td>
                                    <a href="{{ route('admin.ecommerce.product-subscriptions.show', $sub) }}" class="btn btn-sm btn-outline-primary">View</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-secondary-light">No product subscriptions found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($subscriptions->hasPages())
                <div class="mt-3">{{ $subscriptions->links() }}</div>
            @endif
        </div>
    </div>
@endsection
