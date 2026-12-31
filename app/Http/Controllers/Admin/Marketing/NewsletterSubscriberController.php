<?php

namespace App\Http\Controllers\Admin\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Marketing\StoreNewsletterSubscriberRequest;
use App\Http\Requests\Admin\Marketing\UpdateNewsletterSubscriberRequest;
use App\Models\NewsletterSubscriber;
use App\Support\CsvSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NewsletterSubscriberController extends Controller
{
    use \App\Http\Controllers\Admin\ResourceIndexFallbacks;

    public function index(Request $request): View
    {
        $summary = NewsletterSubscriber::query()
            ->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status = 'subscribed' THEN 1 ELSE 0 END), 0) as subscribed_count, COALESCE(SUM(CASE WHEN status = 'unsubscribed' THEN 1 ELSE 0 END), 0) as unsubscribed_count, COALESCE(SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END), 0) as recent_count", [now()->subDays(30)])
            ->first();

        $query = NewsletterSubscriber::query();

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('email', 'like', "%{$term}%")
                    ->orWhere('name', 'like', "%{$term}%");
            });
        }

        if (in_array($request->input('status'), ['subscribed', 'unsubscribed'], true)) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('source')) {
            $query->where('source', trim((string) $request->input('source')));
        }

        $allowedPerPage = [10, 15, 25, 50];
        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        $sources = NewsletterSubscriber::query()
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->distinct()
            ->orderBy('source')
            ->pluck('source');

        return view('admin.marketing.newsletter.index', [
            'subscribers' => $query->latest()->paginate($perPage)->withQueryString(),
            'summary' => $summary,
            'sources' => $sources,
            'perPage' => $perPage,
        ]);
    }

    public function store(StoreNewsletterSubscriberRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $validated['subscribed_at'] = now();
        $validated['unsubscribed_at'] = $validated['status'] === 'unsubscribed' ? now() : null;

        NewsletterSubscriber::create($validated);

        return back()->with('success', 'Subscriber added successfully.');
    }

    public function update(UpdateNewsletterSubscriberRequest $request, NewsletterSubscriber $newsletter): RedirectResponse
    {
        $validated = $request->validated();

        if ($validated['status'] === 'subscribed') {
            $validated['subscribed_at'] = $newsletter->subscribed_at ?? now();
            $validated['unsubscribed_at'] = null;
        } else {
            $validated['unsubscribed_at'] = now();
        }

        $newsletter->update($validated);

        return back()->with('success', 'Subscriber updated successfully.');
    }

    public function destroy(NewsletterSubscriber $newsletter): RedirectResponse
    {
        $newsletter->delete();

        return back()->with('success', 'Subscriber deleted successfully.');
    }

    public function export(Request $request): StreamedResponse
    {
        $status = $request->string('status')->toString();

        $fileName = 'newsletter-subscribers-'.now()->format('Y-m-d-His').'.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
        ];

        return response()->streamDownload(function () use ($status) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Email', 'Name', 'Status', 'Source', 'Subscribed At', 'Unsubscribed At', 'Created At']);

            NewsletterSubscriber::query()
                ->when(in_array($status, ['subscribed', 'unsubscribed'], true), fn ($query) => $query->where('status', $status))
                ->orderBy('email')
                ->chunk(200, function ($subscribers) use ($handle) {
                    foreach ($subscribers as $subscriber) {
                        fputcsv($handle, [
                            CsvSanitizer::escapeCell($subscriber->email),
                            CsvSanitizer::escapeCell($subscriber->name),
                            CsvSanitizer::escapeCell($subscriber->status),
                            CsvSanitizer::escapeCell($subscriber->source),
                            optional($subscriber->subscribed_at)->format('Y-m-d H:i:s'),
                            optional($subscriber->unsubscribed_at)->format('Y-m-d H:i:s'),
                            optional($subscriber->created_at)->format('Y-m-d H:i:s'),
                        ]);
                    }
                });

            fclose($handle);
        }, $fileName, $headers);
    }
}
