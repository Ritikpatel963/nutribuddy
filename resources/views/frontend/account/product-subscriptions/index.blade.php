@extends('layouts.user-panel')
@section('title', 'Product Subscriptions — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-product-subscriptions')

@section('panel-content')
    <div class="page">
        <div class="page-header fade-in d1">
            <div class="page-header-left">
                <h1>Product Subscriptions 🔄</h1>
                <p>Manage monthly AutoPay deliveries, pause/resume schedules, cancel anytime, and download GST invoices</p>
            </div>
        </div>

        @if (session('success'))
            <div style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:12px;padding:12px 16px;margin:16px 0;font-weight:700;">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:12px;padding:12px 16px;margin:16px 0;font-weight:700;">
                {{ session('error') }}
            </div>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:20px 0;">
            <div class="orders-card" style="padding:18px;">
                <div style="font-size:0.8rem;color:var(--muted);font-weight:700;">Active AutoPay Plans</div>
                <div style="font-size:1.7rem;font-weight:900;color:#059669;">{{ $counts['active'] }}</div>
            </div>
            <div class="orders-card" style="padding:18px;">
                <div style="font-size:0.8rem;color:var(--muted);font-weight:700;">Paused Plans</div>
                <div style="font-size:1.7rem;font-weight:900;color:#b45309;">{{ $counts['paused'] }}</div>
            </div>
            <div class="orders-card" style="padding:18px;">
                <div style="font-size:0.8rem;color:var(--muted);font-weight:700;">Total Subscriptions</div>
                <div style="font-size:1.7rem;font-weight:900;color:var(--dk);">{{ $counts['total'] }}</div>
            </div>
        </div>

        <div style="display:flex;flex-direction:column;gap:16px;">
            @forelse ($subscriptions as $sub)
                @php
                    $statusUpper = strtoupper((string) $sub->status);
                    $badgeBg = match ($statusUpper) {
                        'ACTIVE' => '#d1fae5',
                        'PAUSED', 'CUSTOMER_PAUSED' => '#fef3c7',
                        'COMPLETED' => '#e0e7ff',
                        'CANCELLED', 'CUSTOMER_CANCELLED', 'FAILED', 'EXPIRED' => '#fee2e2',
                        default => '#f1f5f9',
                    };
                    $badgeColor = match ($statusUpper) {
                        'ACTIVE' => '#065f46',
                        'PAUSED', 'CUSTOMER_PAUSED' => '#92400e',
                        'COMPLETED' => '#3730a3',
                        'CANCELLED', 'CUSTOMER_CANCELLED', 'FAILED', 'EXPIRED' => '#991b1b',
                        default => '#334155',
                    };
                    $progressPct = $sub->max_cycles > 0 ? min(100, (int) round(($sub->cycles_completed / $sub->max_cycles) * 100)) : 0;
                    $latestOrder = $sub->orders->sortByDesc('id')->first();
                @endphp
                <div class="orders-card" style="padding:22px;">
                    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:16px;">
                        <div style="display:flex;gap:14px;align-items:center;">
                            <div style="width:64px;height:64px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;display:flex;align-items:center;justify-content:center;overflow:hidden;">
                                @if ($sub->product?->primaryImage)
                                    <img src="{{ asset('storage/' . $sub->product->primaryImage->image_path) }}" alt="{{ $sub->product->name }}" style="width:100%;height:100%;object-fit:contain;">
                                @else
                                    <span>📦</span>
                                @endif
                            </div>
                            <div>
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                    <strong style="font-size:1.05rem;color:var(--dk);">{{ $sub->product?->name ?? 'Product Subscription' }}</strong>
                                    <span style="padding:3px 10px;border-radius:999px;font-size:0.75rem;font-weight:800;background:{{ $badgeBg }};color:{{ $badgeColor }};">
                                        {{ $statusUpper }}
                                    </span>
                                </div>
                                <div style="font-size:0.84rem;color:var(--muted);margin-top:3px;">
                                    Variant: <strong>{{ $sub->variant?->name ?: 'Standard' }}</strong> &middot;
                                    Ref: <strong>{{ $sub->cf_sub_reference }}</strong> &middot;
                                    {{ $sub->max_cycles }} Months Plan
                                </div>
                                <div style="font-size:0.82rem;color:#475569;margin-top:4px;">
                                    Month 1: ₹{{ number_format($sub->month_1_price, 2) }} &middot;
                                    Recurring: <strong>₹{{ number_format($sub->recurring_price, 2) }}/mo</strong>
                                    @if ($sub->next_billing_at && $sub->isActive())
                                        &middot; Next AutoPay: <strong>{{ $sub->next_billing_at->format('d M Y') }}</strong>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                            <a href="{{ route('user.product-subscriptions.show', $sub) }}" class="act-btn act-view" style="text-decoration:none;padding:8px 14px;">
                                Details &amp; Invoices
                            </a>
                            @if ($sub->canPause())
                                <form method="POST" action="{{ route('user.product-subscriptions.pause', $sub) }}" style="margin:0;">
                                    @csrf
                                    <button type="submit" class="act-btn" style="background:#fef3c7;color:#92400e;border:none;padding:8px 14px;cursor:pointer;">
                                        Pause
                                    </button>
                                </form>
                            @elseif ($sub->canResume())
                                <form method="POST" action="{{ route('user.product-subscriptions.resume', $sub) }}" style="margin:0;">
                                    @csrf
                                    <button type="submit" class="act-btn" style="background:#d1fae5;color:#065f46;border:none;padding:8px 14px;cursor:pointer;">
                                        Resume
                                    </button>
                                </form>
                            @elseif ($sub->canRenew())
                                <a href="{{ route('user.product-subscriptions.renew', $sub) }}" class="act-btn" style="background:#ede9fe;color:#5b21b6;text-decoration:none;padding:8px 14px;">
                                    Renew Plan
                                </a>
                            @endif
                            @if ($latestOrder)
                                <a href="{{ route('user.orders.invoice-download', $latestOrder) }}" class="act-btn" style="background:#f1f5f9;color:#334155;text-decoration:none;padding:8px 14px;">
                                    Latest Invoice PDF
                                </a>
                            @endif
                        </div>
                    </div>

                    <div style="margin-top:14px;">
                        <div style="display:flex;justify-content:space-between;font-size:0.78rem;color:var(--muted);margin-bottom:4px;">
                            <span>Delivery Progress</span>
                            <strong>{{ $sub->cycles_completed }} of {{ $sub->max_cycles }} cycles delivered</strong>
                        </div>
                        <div style="height:8px;background:#f1f5f9;border-radius:999px;overflow:hidden;">
                            <div style="width:{{ $progressPct }}%;height:100%;background:linear-gradient(90deg, #8b5cf6, #ec4899);"></div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="orders-card" style="text-align:center;padding:60px 20px;">
                    <div style="font-size:3rem;margin-bottom:12px;">🔄</div>
                    <h3 style="color:var(--dk);">No Product Subscriptions Yet</h3>
                    <p style="color:var(--muted);margin-bottom:18px;">Subscribe &amp; Save on your favourite products for automatic monthly delivery.</p>
                    <a href="{{ route('product') }}" class="act-btn act-view" style="text-decoration:none;padding:10px 20px;">Browse Products</a>
                </div>
            @endforelse
        </div>

        @if ($subscriptions->hasPages())
            <div style="margin-top:20px;">{{ $subscriptions->links() }}</div>
        @endif
    </div>
@endsection
