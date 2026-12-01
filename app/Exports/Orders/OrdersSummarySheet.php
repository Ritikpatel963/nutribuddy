<?php

namespace App\Exports\Orders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OrdersSummarySheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(
        private readonly Builder|Collection $orders,
        private readonly array $filters = []
    ) {}

    public function array(): array
    {
        [$totalOrders, $totalGross, $totalSubtotal, $totalTax, $totalShipping, $totalDiscount, $totalCoinsRedeemed, $totalCoinDiscount, $statusCounts, $paymentCounts]
            = $this->orders instanceof Builder
                ? $this->aggregateFromQuery($this->orders)
                : $this->aggregateFromCollection($this->orders);

        $rows = [
            ['NutriBuddy Orders Summary Report'],
            ['Generated At', now()->format('d M Y, h:i A')],
            ['Filter - Status', ! empty($this->filters['status']) ? ucfirst($this->filters['status']) : 'All Statuses'],
            ['Filter - Date Range', (! empty($this->filters['from_date']) ? $this->filters['from_date'] : 'Start').' to '.(! empty($this->filters['to_date']) ? $this->filters['to_date'] : 'Now')],
            [''],
            ['KEY METRICS', 'VALUE'],
            ['Total Orders', $totalOrders],
            ['Total Sales / Gross Revenue (INR)', number_format($totalGross, 2)],
            ['Subtotal (INR)', number_format($totalSubtotal, 2)],
            ['Total Tax / GST (INR)', number_format($totalTax, 2)],
            ['Total Shipping Charges (INR)', number_format($totalShipping, 2)],
            ['Total Discounts (INR)', number_format($totalDiscount, 2)],
            ['Total NB Coins Redeemed', number_format($totalCoinsRedeemed).' coins (INR '.number_format($totalCoinDiscount, 2).')'],
            [''],
            ['ORDER STATUS BREAKDOWN', 'COUNT', 'TOTAL VALUE (INR)'],
        ];

        foreach ($statusCounts as $st => $data) {
            $rows[] = [
                ucfirst($st),
                $data['count'],
                number_format($data['total'], 2),
            ];
        }

        $rows[] = [''];
        $rows[] = ['PAYMENT METHOD BREAKDOWN', 'COUNT', 'TOTAL VALUE (INR)'];

        foreach ($paymentCounts as $method => $data) {
            $rows[] = [
                strtoupper($method),
                $data['count'],
                number_format($data['total'], 2),
            ];
        }

        return $rows;
    }

    /** @return array<int, mixed> */
    private function aggregateFromQuery(Builder $query): array
    {
        $totals = (clone $query)->toBase()->cloneWithout(['orders', 'columns', 'limit', 'offset'])
            ->selectRaw('
                COUNT(*) as total_orders,
                COALESCE(SUM(grand_total), 0) as total_gross,
                COALESCE(SUM(subtotal), 0) as total_subtotal,
                COALESCE(SUM(tax_total), 0) as total_tax,
                COALESCE(SUM(shipping_total), 0) as total_shipping,
                COALESCE(SUM(discount_total), 0) as total_discount,
                COALESCE(SUM(coins_redeemed), 0) as total_coins_redeemed,
                COALESCE(SUM(coin_discount), 0) as total_coin_discount
            ')
            ->first();

        $statusCounts = (clone $query)->toBase()->cloneWithout(['orders', 'columns', 'limit', 'offset'])
            ->selectRaw("COALESCE(NULLIF(status, ''), 'unknown') as label, COUNT(*) as count, COALESCE(SUM(grand_total), 0) as total")
            ->groupBy('label')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->label => ['count' => (int) $row->count, 'total' => (float) $row->total]]);

        $paymentCounts = (clone $query)->toBase()->cloneWithout(['orders', 'columns', 'limit', 'offset'])
            ->selectRaw("LOWER(COALESCE(NULLIF(payment_method, ''), 'other')) as label, COUNT(*) as count, COALESCE(SUM(grand_total), 0) as total")
            ->groupBy('label')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->label => ['count' => (int) $row->count, 'total' => (float) $row->total]]);

        return [
            (int) ($totals->total_orders ?? 0),
            (float) ($totals->total_gross ?? 0),
            (float) ($totals->total_subtotal ?? 0),
            (float) ($totals->total_tax ?? 0),
            (float) ($totals->total_shipping ?? 0),
            (float) ($totals->total_discount ?? 0),
            (int) ($totals->total_coins_redeemed ?? 0),
            (float) ($totals->total_coin_discount ?? 0),
            $statusCounts,
            $paymentCounts,
        ];
    }

    /** @return array<int, mixed> */
    private function aggregateFromCollection(Collection $orders): array
    {
        return [
            $orders->count(),
            (float) $orders->sum('grand_total'),
            (float) $orders->sum('subtotal'),
            (float) $orders->sum('tax_total'),
            (float) $orders->sum('shipping_total'),
            (float) $orders->sum('discount_total'),
            (int) $orders->sum('coins_redeemed'),
            (float) $orders->sum('coin_discount'),
            $orders->groupBy('status')->map(fn ($group) => [
                'count' => $group->count(),
                'total' => (float) $group->sum('grand_total'),
            ]),
            $orders->groupBy(fn ($o) => strtolower((string) ($o->payment_method ?: 'other')))->map(fn ($group) => [
                'count' => $group->count(),
                'total' => (float) $group->sum('grand_total'),
            ]),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            6 => ['font' => ['bold' => true]],
            15 => ['font' => ['bold' => true]],
        ];
    }

    public function title(): string
    {
        return 'Orders Summary';
    }
}
