<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    @php
        $resolvedInvoiceNo = $invoiceNumber ?? \App\Services\Ecommerce\InvoiceNumberService::formatDietSubscriptionNumber($subscription->id);
    @endphp
    <title>Subscription Invoice {{ $resolvedInvoiceNo }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; padding: 36px; font-size: 12px; }
        .head { border-bottom: 2.5px solid #ec4899; padding-bottom: 18px; }
        .logo { max-height: 70px; max-width: 260px; height: auto; width: auto; display: block; margin-bottom: 10px; }
        .right-meta { float: right; text-align: right; }
        .right-meta h1 { color: #ec4899; margin: 0 0 6px 0; font-size: 24px; font-weight: 800; }
        .legal-tag { display: inline-block; background: #f3f4f6; border: 1px solid #d1d5db; padding: 2px 7px; border-radius: 4px; font-size: 10px; font-weight: bold; color: #1f2937; margin-top: 4px; margin-right: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 28px; }
        th, td { padding: 12px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        th { background: #f8fafc; font-weight: bold; color: #475569; }
        .total { text-align: right; font-size: 16px; font-weight: bold; margin-top: 24px; color: #7c3aed; }
    </style>
</head>
<body>
@php
    $company = \App\Services\Ecommerce\InvoiceCompanyProfile::resolve();
    $logoBase64 = $company['logoBase64'];
    $companyName = $company['companyName'];
    $companyAddress = $company['companyAddress'];
    $companyPhone = $company['companyPhone'];
    $companyEmail = $company['companyEmail'];
    $companyGst = $company['companyGst'];
    $phoneIconUri = \App\Services\Ecommerce\InvoiceCompanyProfile::pdfIconUri('phone');
    $emailIconUri = \App\Services\Ecommerce\InvoiceCompanyProfile::pdfIconUri('email');
@endphp
<div class="head">
    <div class="right-meta">
        <h1>INVOICE</h1>
        <div style="font-size: 11px;">Invoice #: <strong>{{ $resolvedInvoiceNo }}</strong></div>
    </div>
    @if($logoBase64)
        <img class="logo" src="{{ $logoBase64 }}" alt="{{ $companyName }}">
    @else
        <div style="font-size: 20px; font-weight: bold; color: #ec4899; margin-bottom: 6px;">{{ $companyName }}</div>
    @endif
    <p style="margin: 4px 0 0 0; line-height: 1.5;">
        <strong>{{ $companyName }}</strong><br>
        @if($companyAddress) {{ $companyAddress }}<br> @endif
        @if($companyPhone)
            <img src="{{ $phoneIconUri }}" alt="" style="width:10px;height:10px;vertical-align:middle;margin-right:3px;"> {{ $companyPhone }}
        @endif
        @if($companyEmail)
            &nbsp;|&nbsp; <img src="{{ $emailIconUri }}" alt="" style="width:10px;height:10px;vertical-align:middle;margin-right:3px;"> {{ $companyEmail }}
        @endif
    </p>
    <div>
        <span class="legal-tag">GSTIN: {{ $companyGst ?: 'Not Set' }}</span>
    </div>
</div>
<table>
    <tr>
        <th>Bill to</th>
        <th>Plan details</th>
    </tr>
    <tr>
        <td>
            <strong>{{ $subscription->user->name }}</strong><br>
            {{ $subscription->user->email }}<br>
            {{ $subscription->user->phone ?? '' }}<br>
            Customer GSTIN: <strong>{{ $subscription->user?->gstin ?: 'URP (Unregistered)' }}</strong>
        </td>
        <td>
            <strong>{{ $subscription->subscriptionPlan?->name ?? $subscription->model }}</strong><br>
            Child: {{ $subscription->child?->name }}<br>
            Valid: {{ $subscription->starts_at?->format('d M Y') }} – {{ $subscription->expires_at?->format('d M Y') }}<br>
            Payment: {{ strtoupper($subscription->payment_status) }}
        </td>
    </tr>
</table>
<div class="total">Total paid: ₹{{ number_format((float) $subscription->amount_paid, 2) }}</div>
<p style="margin-top: 45px; color: #6b7280; font-size: 10px;">This is a computer-generated invoice and does not require a signature.</p>
</body>
</html>
