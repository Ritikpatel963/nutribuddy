<?php

namespace App\Http\Controllers\Admin\Support;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Support\ReplySupportTicketRequest;
use App\Http\Requests\Admin\Support\StoreSupportTicketRequest;
use App\Http\Requests\Admin\Support\UpdateSupportTicketRequest;
use App\Models\SupportTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    use ResourceIndexFallbacks;

    public function index(Request $request): View
    {
        $summary = SupportTicket::query()
            ->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END), 0) as open_count, COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count, COALESCE(SUM(CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END), 0) as resolved_count")
            ->first();

        $query = SupportTicket::query()->with('user:id,name,email,phone');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('ticket_number', 'like', "%{$term}%")
                    ->orWhere('subject', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
            });
        }

        if (in_array($request->input('status'), ['open', 'in_progress', 'resolved', 'closed'], true)) {
            $query->where('status', $request->input('status'));
        }

        if (in_array($request->input('priority'), ['low', 'medium', 'high'], true)) {
            $query->where('priority', $request->input('priority'));
        }

        $allowedPerPage = [10, 15, 25, 50];
        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        return view('admin.support.support-tickets.index', [
            'tickets' => $query->latest()->paginate($perPage)->withQueryString(),
            'summary' => $summary,
            'perPage' => $perPage,
        ]);
    }

    public function store(StoreSupportTicketRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $validated['ticket_number'] = 'NB-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        $validated['last_replied_at'] = now();

        SupportTicket::create($validated);

        return back()->with('success', 'Support ticket created successfully.');
    }

    public function update(UpdateSupportTicketRequest $request, SupportTicket $supportTicket): RedirectResponse
    {
        $validated = $request->validated();

        $validated['last_replied_at'] = now();

        $supportTicket->update($validated);

        return back()->with('success', 'Support ticket updated successfully.');
    }

    public function show(SupportTicket $supportTicket): View
    {
        $supportTicket->load('messages.user');

        return view('admin.support.support-tickets.show', [
            'ticket' => $supportTicket,
        ]);
    }

    public function reply(ReplySupportTicketRequest $request, SupportTicket $supportTicket): RedirectResponse
    {
        $supportTicket->messages()->create([
            'user_id' => $request->user('admin')?->id,
            'is_admin' => true,
            'message' => $request->message,
        ]);

        $supportTicket->update(['last_replied_at' => now(), 'status' => 'in_progress']);

        return back()->with('success', 'Reply sent successfully.');
    }

    public function destroy(SupportTicket $supportTicket): RedirectResponse
    {
        $supportTicket->delete();

        return redirect()->route('admin.ecommerce.support-tickets.index')->with('success', 'Support ticket deleted successfully.');
    }
}
