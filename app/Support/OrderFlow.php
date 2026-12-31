<?php

namespace App\Support;

class OrderFlow
{
    public const ORDER_STATUSES = [
        'pending',
        'confirmed',
        'processing',
        'packed',
        'shipped',
        'delivered',
        'cancelled',
        'returned',
    ];

    public const FULFILLMENT_STATUSES = [
        'unfulfilled',
        'partially_fulfilled',
        'fulfilled',
    ];

    public const PAYMENT_STATUSES = [
        'pending',
        'paid',
        'failed',
        'refunded',
        'partially_refunded',
    ];

    public const RETURN_STATUSES = [
        'pending',
        'approved',
        'pickup_scheduled',
        'pickup_done',
        'in_transit',
        'product_received',
        'rejected',
        'refund_processed',
        'completed',
    ];

    /** Allowed admin transitions between return statuses; terminal states cannot revert. */
    public const RETURN_STATUS_TRANSITIONS = [
        'pending' => ['approved', 'rejected', 'pickup_scheduled', 'refund_processed', 'completed'],
        'approved' => ['pickup_scheduled', 'pickup_done', 'in_transit', 'product_received', 'refund_processed', 'completed', 'rejected'],
        'pickup_scheduled' => ['pickup_done', 'in_transit', 'product_received', 'refund_processed', 'completed', 'rejected'],
        'pickup_done' => ['in_transit', 'product_received', 'refund_processed', 'completed', 'rejected'],
        'in_transit' => ['product_received', 'refund_processed', 'completed', 'rejected'],
        'product_received' => ['refund_processed', 'completed', 'rejected'],
        'refund_processed' => ['completed'],
        'completed' => [],
        'rejected' => [],
    ];

    public static function canAdminMoveReturnTo(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        return in_array($to, self::RETURN_STATUS_TRANSITIONS[$from] ?? [], true);
    }

    /** Return statuses representing active/fulfilled return requests (excluding rejected). */
    public const ACTIVE_RETURN_STATUSES = [
        'pending',
        'approved',
        'pickup_scheduled',
        'pickup_done',
        'in_transit',
        'product_received',
        'refund_processed',
        'completed',
    ];

    /** Return statuses considered approved/progressed toward refund (excluding pending & rejected). */
    public const APPROVED_REFUND_RETURN_STATUSES = [
        'approved',
        'pickup_scheduled',
        'pickup_done',
        'in_transit',
        'product_received',
        'refund_processed',
        'completed',
    ];

    /** Return progress stages shown sequentially in timelines and customer progress bars. */
    public const RETURN_PROGRESS_STAGES = [
        'pending',
        'approved',
        'pickup_scheduled',
        'pickup_done',
        'in_transit',
        'product_received',
        'refund_processed',
        'completed',
    ];

    /** Return statuses where refund settlement/closure has occurred or been initiated. */
    public const REFUND_PHASE_RETURN_STATUSES = [
        'refund_processed',
        'completed',
    ];

    public const RETURN_STATUS_LABELS = [
        'pending' => 'Pending Approval',
        'approved' => 'Approved',
        'pickup_scheduled' => 'Pickup Scheduled',
        'pickup_done' => 'Pickup Done',
        'in_transit' => 'In Transit',
        'product_received' => 'Product Received',
        'rejected' => 'Rejected',
        'refund_processed' => 'Refund Processed',
        'completed' => 'Refund Completed',
    ];

    public static function returnStatusLabel(?string $status): string
    {
        $normalized = strtolower(trim((string) $status));
        if ($normalized === 'received') {
            $normalized = 'product_received';
        }

        return self::RETURN_STATUS_LABELS[$normalized]
            ?? ($normalized !== '' ? ucwords(str_replace('_', ' ', $normalized)) : 'Unknown');
    }

    public static function returnStatusBadgeVariant(?string $status): string
    {
        return match (strtolower(trim((string) $status))) {
            'completed' => 'success',
            'refund_processed' => 'primary',
            'approved', 'pickup_done', 'in_transit', 'product_received', 'received' => 'info',
            'rejected' => 'danger',
            default => 'warning',
        };
    }

    public const RETURN_REASONS = [
        'Defective Product',
        'Wrong Product Sent',
        'Product Damaged on Arrival',
        'Expired Product',
        'Quality not as expected',
        'Changed my mind',
        'Others',
    ];

    public const CANCEL_REASONS = [
        'Ordered by mistake',
        'Found a better price elsewhere',
        'Delivery taking too long',
        'Need to change delivery address or items',
        'Want to change payment method',
        'Other',
    ];

    public const STATUS_TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'cancelled'],
        'processing' => ['packed', 'cancelled'],
        'packed' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered' => ['returned'],
        'cancelled' => [],
        'returned' => [],
    ];

    public static function canMoveTo(string $from, string $to): bool
    {
        $allowedTransitions = self::STATUS_TRANSITIONS[$from] ?? [];

        return in_array($to, $allowedTransitions, true);
    }

    public static function canAdminMoveTo(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }

        if ($to === 'delivered' && ! in_array($from, ['cancelled', 'returned'], true)) {
            return true;
        }

        return self::canMoveTo($from, $to);
    }
}
