@extends('layouts.user-panel')
@section('title', 'NB Coins Wallet — NutriBuddy Kids')
@section('panel-page-class', 'panel-userdashboard panel-wallet')

@section('panel-content')
    <div class="ud-main">

        <div class="page">
            <!-- WALLET HEADER -->
       

            <!-- QUICK INFO -->
            <div class="stats-grid">
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: var(--mnl); color: #16a36a">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <circle cx="12" cy="12" r="9" />
                            <path d="m7.5 12.5 3 3 6-7" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num" id="wallet-available">{{ $availableCoins }}</div>
                        <div class="lbl">Available Coins</div>
                    </div>
                </div>
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: #fef3c7; color: #b7791f">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 7v5l3 2" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num" id="wallet-pending">{{ $pendingCoins }}</div>
                        <div class="lbl">Pending Coins (unlock 7 days after delivery)</div>
                    </div>
                </div>
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: var(--mnl); color: var(--or)">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <ellipse cx="12" cy="6" rx="8" ry="3" />
                            <path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num">{{ $transactions->where('type', 'earned')->where('status', '!=', 'cancelled')->sum('amount') }}</div>
                        <div class="lbl">Total Earned</div>
                    </div>
                </div>
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: #ffe4e6; color: #e11d48">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <rect x="3" y="6" width="18" height="15" rx="2" />
                            <path d="M3 10h18m-9 3 3 3m0 0-3 3m3-3h-5" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num">{{ $transactions->where('type', 'spent')->sum('amount') }}</div>
                        <div class="lbl">Total Spent</div>
                    </div>
                </div>
            </div>

            <!-- TRANSACTION HISTORY -->
            <div class="box" style="margin-top: 24px;">
                <div class="box-head">
                    <h3>📜 Transaction History</h3>
                </div>
                <div style="overflow-x:auto">
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Description</th>
                                <th>Type</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transactions as $trx)
                                <tr>
                                    <td>{{ $trx->created_at->format('d M, Y') }}</td>
                                    <td style="font-size: 0.85rem; color: var(--text-light);">
                                        {{ $trx->description }}
                                        @if($trx->order)
                                            <br><small>Order: #{{ $trx->order->order_number }}</small>
                                        @endif
                                    </td>
                                    @php
                                        $isCancelledLot = $trx->status === 'cancelled';
                                        $cancelledDisplayAmt = $isCancelledLot
                                            ? max((int) ($trx->reversed_amount ?? 0), (int) $trx->amount)
                                            : (int) $trx->amount;
                                        $isPositiveType = in_array($trx->type, ['earned', 'refunded', 'bonus'], true);
                                    @endphp
                                    <td>
                                        <span class="status-badge {{ $isCancelledLot ? 's-cancelled' : ($isPositiveType ? 's-delivered' : 's-cancelled') }}"
                                            style="font-size: 0.7rem;">
                                            {{ $trx->status === 'pending' ? 'PENDING' : ($isCancelledLot ? 'CANCELLED' : ($trx->reason === 'expired' ? 'EXPIRED' : strtoupper($trx->type))) }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($isCancelledLot)
                                            <strong style="color: #94a3b8; text-decoration: line-through;">
                                                {{ $cancelledDisplayAmt > 0 ? '- ' . $cancelledDisplayAmt : 'Cancelled' }}
                                            </strong>
                                        @else
                                            <strong style="color: {{ $isPositiveType ? '#00a870' : '#e11d48' }};">
                                                {{ $isPositiveType ? '+' : '-' }} {{ $trx->amount }}
                                            </strong>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="text-align: center; padding: 40px; color: var(--text-light);">
                                        <div style="font-size: 2rem; margin-bottom: 10px;">🍃</div>
                                        No transactions yet. Start shopping to earn NB Coins!
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div style="padding: 20px;">
                    {{ $transactions->links() }}
                </div>
            </div>

            <!-- HOW IT WORKS -->
            <div class="box" style="margin-top: 30px; background: #fcfdfe;">
                <div class="box-head">
                    <h3>💡 How NB Coins Work?</h3>
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <h4>🛍️ Earn</h4>
                        <p>Earn coins on every purchase! Look for the "NB Coins" badge on product pages to see how many
                            you'll get automatically after your order is confirmed.</p>
                    </div>
                    <div class="info-item">
                        <h4>✨ Redeem</h4>
                        <p>Use your coins at checkout to get instant discounts. <strong>10 coins = ₹1</strong> off your
                            total amount. Just move the slider at checkout!</p>
                    </div>
                    <div class="info-item">
                        <h4>🛡️ Limits</h4>
                        <p>You can redeem coins for up to <strong>30%</strong> of your total order value. The more you shop,
                            the more you save on NutriBuddy!</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
