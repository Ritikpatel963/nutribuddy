<?php

namespace App\Services\Shipping;

use App\Models\Order;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ShiprocketService
{
    private string $baseUrl;

    private string $email;

    private string $password;

    public function __construct()
    {
        $this->baseUrl = config('services.shiprocket.base_url', 'https://apiv2.shiprocket.in');
        $this->email = (string) (config('services.shiprocket.email') ?? '');
        $this->password = (string) (config('services.shiprocket.password') ?? '');
    }

    /**
     * Get a valid Shiprocket Bearer Token
     */
    private function getToken(): string
    {
        $cacheKey = 'shiprocket_token';

        $lock = Cache::lock('shiprocket_token_lock', 15);

        return $lock->block(10, function () use ($cacheKey): string {
            if (Cache::has($cacheKey)) {
                return (string) Cache::get($cacheKey);
            }

            if (empty($this->email) || empty($this->password)) {
                throw new Exception('Shiprocket credentials are not configured in .env (SHIPROCKET_EMAIL, SHIPROCKET_PASSWORD).');
            }

            $response = Http::timeout(15)->post("{$this->baseUrl}/v1/external/auth/login", [
                'email' => $this->email,
                'password' => $this->password,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $token = $data['token'] ?? null;

                if ($token) {
                    // Token is valid for 10 days, cache for 9 days to be safe
                    Cache::put($cacheKey, $token, now()->addDays(9));

                    return (string) $token;
                }
            }

            Log::error('Shiprocket Authentication Failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new Exception('Failed to authenticate with Shiprocket API.');
        });
    }

    /**
     * Authenticated call for the shipment actions below. Retries once with a fresh token on HTTP 401.
     *
     * @param  array<string, mixed>  $payload  Sent as JSON, or as the query string for GET.
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $payload = [], bool $retryAuth = true): array
    {
        $method = strtoupper($method);
        $url = rtrim($this->baseUrl, '/').'/v1/external/'.ltrim($path, '/');

        $response = Http::withToken($this->getToken())
            ->acceptJson()
            ->timeout(20)
            ->send($method, $url, $method === 'GET' ? ['query' => $payload] : ['json' => $payload]);

        if ($response->status() === 401 && $retryAuth) {
            Cache::forget('shiprocket_token');

            return $this->request($method, $path, $payload, false);
        }

        if ($response->failed()) {
            Log::error('Shiprocket request failed', [
                'path' => $path,
                'status' => $response->status(),
                'response' => $response->body(),
            ]);

            throw new RuntimeException($this->errorMessage($response->json(), $response->status()));
        }

        return $response->json() ?? [];
    }

    private function errorMessage(mixed $json, int $status): string
    {
        $parts = [];

        if (is_array($json)) {
            if (isset($json['message']) && is_string($json['message'])) {
                $parts[] = $json['message'];
            }
            if (isset($json['errors']) && is_array($json['errors'])) {
                $first = collect($json['errors'])->flatten()->first();
                if (is_string($first)) {
                    $parts[] = $first;
                }
            }
        }

        return $parts !== []
            ? 'Shiprocket: '.implode(' ', $parts)
            : "Shiprocket request failed (HTTP {$status}).";
    }

    /**
     * Create an order on Shiprocket
     *
     * @param  array{length?: float|int|string|null, breadth?: float|int|string|null, height?: float|int|string|null, weight?: float|int|string|null}  $package
     */
    public function createOrder(Order $order, array $package = []): array
    {
        $order->loadMissing('items.product');

        $isCod = in_array(strtolower((string) $order->payment_method), ['cod', 'cash_on_delivery'], true);
        $paymentMethod = $isCod ? 'COD' : 'Prepaid';

        $orderItems = [];
        foreach ($order->items as $item) {
            $units = max(1, (int) $item->quantity);
            $lineDiscount = round(max(0.0, (float) ($item->discount_amount ?? 0)), 2);
            $grossSnapshot = data_get($item->item_snapshot, 'gross_line_total');
            $linePostDiscountGross = $grossSnapshot !== null
                ? (float) $grossSnapshot
                : ((float) ($item->line_total ?? ($item->unit_price * $units)) + (float) ($item->tax_amount ?? 0));
            $inclusiveUnitPrice = round(max(0.0, ($linePostDiscountGross + $lineDiscount) / $units), 2);

            // Fallback to stored unit_price if net/tax snapshot is absent (e.g. legacy rows)
            if ($inclusiveUnitPrice <= 0 && (float) $item->unit_price > 0) {
                $inclusiveUnitPrice = round((float) $item->unit_price, 2);
            }

            $hsn = trim((string) (data_get($item->item_snapshot, 'hsn_code') ?: ($item->product?->hsn_code ?? '')));

            $orderItems[] = [
                'name' => $item->product_name,
                'sku' => $item->sku ?: 'SKU-'.$item->product_id,
                'units' => $units,
                'selling_price' => $inclusiveUnitPrice,
                'discount' => '',
                'tax' => (float) ($item->tax_percent ?? 0) > 0 ? round((float) $item->tax_percent, 2) : '',
                'hsn' => $hsn,
            ];
        }

        $billingSameAsShipping = (bool) ($order->billing_same_as_shipping ?? true);
        [$billingFirst, $billingLast] = $this->splitName((string) ($order->billing_name ?: ($order->customer_name ?: $order->shipping_name)));
        [$shippingFirst, $shippingLast] = $this->splitName((string) ($order->shipping_name ?: $order->customer_name));

        $fallbackEmail = $this->resolveContactEmail($order);
        $billingPhone = $this->normalizePhone($order->billing_phone ?: ($order->customer_phone ?: $order->shipping_phone));
        $shippingPhone = $this->normalizePhone($order->shipping_phone ?: ($order->customer_phone ?: $billingPhone));

        $shippingCharges = round(max(0.0, (float) $order->shipping_total), 2);
        $codCharges = round(max(0.0, (float) data_get($order->pricing_snapshot, 'cod_fee', 0)), 2);
        $onlineSwitchDiscount = round(max(0.0, (float) data_get($order->pricing_snapshot, 'online_switch_discount', 0)), 2);
        $totalDiscount = round(max(
            0.0,
            (float) $order->discount_total + (float) $order->coin_discount + $onlineSwitchDiscount
        ), 2);
        $subTotal = max(0.0, round((float) $order->grand_total - $shippingCharges - $codCharges + $totalDiscount, 2));

        $payload = [
            'order_id' => $order->order_number,
            'order_date' => ($order->placed_at ?: $order->created_at ?? now())->format('Y-m-d H:i'),
            'pickup_location' => config('services.shiprocket.pickup_location', 'work'),
            'channel_id' => '',
            'comment' => $order->customer_note ?? '',
            'billing_customer_name' => $billingFirst,
            'billing_last_name' => $billingLast,
            'billing_address' => $billingSameAsShipping
                ? $order->shipping_address_line_1
                : ($order->billing_address_line_1 ?: $order->shipping_address_line_1),
            'billing_address_2' => $billingSameAsShipping
                ? ($order->shipping_address_line_2 ?? '')
                : ($order->billing_address_line_2 ?? ''),
            'billing_city' => $billingSameAsShipping
                ? $order->shipping_city
                : ($order->billing_city ?: $order->shipping_city),
            'billing_pincode' => $billingSameAsShipping
                ? $order->shipping_postal_code
                : ($order->billing_postal_code ?: $order->shipping_postal_code),
            'billing_state' => $billingSameAsShipping
                ? $order->shipping_state
                : ($order->billing_state ?: $order->shipping_state),
            'billing_country' => $billingSameAsShipping
                ? ($order->shipping_country ?? 'India')
                : ($order->billing_country ?: ($order->shipping_country ?? 'India')),
            'billing_email' => $fallbackEmail,
            'billing_phone' => $billingPhone,

            'shipping_is_billing' => $billingSameAsShipping,
            'shipping_customer_name' => $shippingFirst,
            'shipping_last_name' => $shippingLast,
            'shipping_address' => $order->shipping_address_line_1,
            'shipping_address_2' => $order->shipping_address_line_2 ?? '',
            'shipping_city' => $order->shipping_city,
            'shipping_pincode' => $order->shipping_postal_code,
            'shipping_country' => $order->shipping_country ?? 'India',
            'shipping_state' => $order->shipping_state,
            'shipping_email' => $fallbackEmail,
            'shipping_phone' => $shippingPhone,

            'order_items' => $orderItems,

            'payment_method' => $paymentMethod,
            'shipping_charges' => $shippingCharges,
            'giftwrap_charges' => 0,
            'transaction_charges' => $codCharges,
            'total_discount' => $totalDiscount,
            'sub_total' => $subTotal,
        ];

        $dimensions = $this->resolvePackageDimensions($order, $package);
        $payload['length'] = $dimensions['length'];
        $payload['breadth'] = $dimensions['breadth'];
        $payload['height'] = $dimensions['height'];
        $payload['weight'] = $dimensions['weight'];

        return $this->request('post', 'orders/create/adhoc', $payload);
    }

    /**
     * @param  array{length?: float|int|string|null, breadth?: float|int|string|null, height?: float|int|string|null, weight?: float|int|string|null}  $package
     * @return array{length: float, breadth: float, height: float, weight: float}
     */
    public function resolvePackageDimensions(Order $order, array $package = []): array
    {
        return [
            'length' => $this->normalizeMetric($package['length'] ?? $order->package_length ?? null, 10.0, 0.5),
            'breadth' => $this->normalizeMetric($package['breadth'] ?? $order->package_breadth ?? null, 10.0, 0.5),
            'height' => $this->normalizeMetric($package['height'] ?? $order->package_height ?? null, 10.0, 0.5),
            'weight' => $this->normalizeMetric($package['weight'] ?? $order->package_weight ?? null, 0.5, 0.05),
        ];
    }

    private function normalizeMetric(mixed $value, float $default, float $min): float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return $default;
        }

        return round(max($min, (float) $value), 2);
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = explode(' ', trim($name) ?: 'Customer', 2);

        return [$parts[0], trim($parts[1] ?? '') !== '' ? trim($parts[1]) : '.'];
    }

    private function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return $digits !== '' ? $digits : '9999999999';
    }

    private function resolveContactEmail(Order $order): string
    {
        $candidate = trim((string) ($order->customer_email ?? ''));
        if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
            return $candidate;
        }

        $storeEmail = trim((string) (\App\Support\StorefrontSettings::resolve()['email'] ?? ''));
        if ($storeEmail !== '' && filter_var($storeEmail, FILTER_VALIDATE_EMAIL)) {
            return $storeEmail;
        }

        $host = parse_url((string) config('app.url', 'https://nutribuddy.in'), PHP_URL_HOST) ?: 'nutribuddy.in';

        return 'orders@'.$host;
    }

    /**
     * Assign a courier and AWB to the order's shipment. Pass a courier id to force a courier, or null to let Shiprocket pick.
     *
     * @return array{awb_code: string, courier_name: ?string, courier_company_id: mixed}
     */
    public function assignAwb(Order $order, ?int $courierId = null): array
    {
        $payload = ['shipment_id' => (int) $order->shiprocket_shipment_id];
        if ($courierId) {
            $payload['courier_id'] = $courierId;
        }

        $json = $this->request('post', 'courier/assign/awb', $payload);
        $awb = data_get($json, 'response.data.awb_code');

        if ((int) data_get($json, 'awb_assign_status', 0) !== 1 || blank($awb)) {
            $reason = data_get($json, 'message');
            if (! is_string($reason) || $reason === '') {
                $reason = data_get($json, 'response.data.awb_assign_error');
            }

            throw new RuntimeException('Shiprocket: '.(is_string($reason) && $reason !== '' ? $reason : 'AWB could not be assigned.'));
        }

        return [
            'awb_code' => (string) $awb,
            'courier_name' => data_get($json, 'response.data.courier_name'),
            'courier_company_id' => data_get($json, 'response.data.courier_company_id'),
        ];
    }

    /** @return array{pickup_status: mixed, pickup_scheduled_date: mixed} */
    public function generatePickup(Order $order): array
    {
        $json = $this->request('post', 'courier/generate/pickup', [
            'shipment_id' => [(int) $order->shiprocket_shipment_id],
        ]);

        if (array_key_exists('pickup_status', $json) && (int) $json['pickup_status'] !== 1) {
            $reason = data_get($json, 'message');

            throw new RuntimeException('Shiprocket: '.(is_string($reason) && $reason !== '' ? $reason : 'Pickup could not be scheduled.'));
        }

        return [
            'pickup_status' => data_get($json, 'pickup_status'),
            'pickup_scheduled_date' => data_get($json, 'response.pickup_scheduled_date') ?? data_get($json, 'pickup_scheduled_date'),
        ];
    }

    public function generateLabel(Order $order): string
    {
        $json = $this->request('post', 'courier/generate/label', [
            'shipment_id' => [(int) $order->shiprocket_shipment_id],
        ]);

        $url = data_get($json, 'label_url');

        if ((int) data_get($json, 'label_created', 0) !== 1 || ! is_string($url) || $url === '') {
            $reason = data_get($json, 'message');

            throw new RuntimeException('Shiprocket: '.(is_string($reason) && $reason !== '' ? $reason : 'Label could not be generated. Assign an AWB first.'));
        }

        return $url;
    }

    /**
     * Fetch tracking for the order's AWB.
     *
     * @return array{status: ?string, etd: mixed, activities: list<array<string, mixed>>, error: mixed}
     */
    public function track(Order $order): array
    {
        $json = $this->request('get', 'courier/track/awb/'.rawurlencode((string) $order->awb_code));
        $data = data_get($json, 'tracking_data', []);

        $status = data_get($data, 'shipment_track.0.current_status');
        $activities = data_get($data, 'shipment_track_activities', []);

        return [
            'status' => is_string($status) && $status !== '' ? $status : null,
            'etd' => data_get($data, 'etd'),
            'activities' => is_array($activities) ? array_values(array_filter($activities, 'is_array')) : [],
            'error' => data_get($data, 'error'),
        ];
    }

    /** Cancel the order on Shiprocket (works only before the courier has picked it up). */
    public function cancelOrder(Order $order): void
    {
        $response = $this->request('post', 'orders/cancel', ['ids' => [(int) $order->shiprocket_order_id]]);
        $statusCode = $response['status_code'] ?? $response['status'] ?? null;
        if ($statusCode !== null && is_numeric($statusCode) && (int) $statusCode >= 400) {
            throw new Exception((string) ($response['message'] ?? 'Shiprocket rejected order cancellation.'));
        }
    }

    /**
     * Act on an NDR (failed delivery attempt): action is "re-attempt" or "return".
     *
     * @return array<string, mixed>
     */
    public function ndrAction(Order $order, string $action, ?string $comments = null, ?string $deferredDate = null): array
    {
        $payload = ['action' => $action];
        if ($comments) {
            $payload['comments'] = $comments;
        }
        if ($deferredDate) {
            $payload['deferred_date'] = $deferredDate;
        }

        return $this->request('post', 'ndr/'.rawurlencode((string) $order->awb_code).'/action', $payload);
    }
}
