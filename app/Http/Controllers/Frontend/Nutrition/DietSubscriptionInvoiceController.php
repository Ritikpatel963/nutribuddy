<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Models\DietSubscription;
use App\Services\Ecommerce\InvoiceNumberService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class DietSubscriptionInvoiceController extends Controller
{
    public function download(Request $request, DietSubscription $subscription)
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        $subscription->load(['user', 'child', 'subscriptionPlan']);
        $invoiceNumber = InvoiceNumberService::formatDietSubscriptionNumber($subscription->id);

        return Pdf::loadView('pdf.invoices.diet-subscription', compact('subscription', 'invoiceNumber'))
            ->setPaper('a4')
            ->download($invoiceNumber.'.pdf');
    }
}
