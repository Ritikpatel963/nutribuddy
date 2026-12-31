<?php

namespace App\Http\Controllers\Admin\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Administration\UpdatePodcastLeadRequest;
use App\Models\PodcastLead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PodcastLeadController extends Controller
{
    public function index(Request $request): View
    {
        $selectedType = $request->string('type')->trim()->toString();
        $selectedStatus = $request->string('status')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $allowedPerPage = [10, 15, 25, 50];
        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        $query = PodcastLead::query()
            ->ofType($selectedType)
            ->ofStatus($selectedStatus);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%")
                    ->orWhere('expertise', 'like', "%{$search}%");
            });
        }

        $leads = $query->latest('id')->paginate($perPage)->withQueryString();

        $summary = PodcastLead::query()
            ->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN lead_type = 'question' THEN 1 ELSE 0 END), 0) as questions, COALESCE(SUM(CASE WHEN lead_type = 'guest' THEN 1 ELSE 0 END), 0) as guests, COALESCE(SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END), 0) as new_count")
            ->first();

        $counts = [
            'total' => (int) ($summary->total ?? 0),
            'questions' => (int) ($summary->questions ?? 0),
            'guests' => (int) ($summary->guests ?? 0),
            'new' => (int) ($summary->new_count ?? 0),
        ];

        return view('admin.administration.podcast-leads.index', [
            'leads' => $leads,
            'counts' => $counts,
            'selectedType' => $selectedType,
            'selectedStatus' => $selectedStatus,
            'types' => PodcastLead::TYPES,
            'statuses' => PodcastLead::STATUSES,
            'perPage' => $perPage,
        ]);
    }

    public function update(UpdatePodcastLeadRequest $request, PodcastLead $podcastLead): RedirectResponse
    {
        $validated = $request->validated();

        $podcastLead->update([
            'status' => $validated['status'],
            'admin_note' => isset($validated['admin_note']) && trim((string) $validated['admin_note']) !== ''
                ? trim((string) $validated['admin_note'])
                : null,
        ]);

        return back()->with('success', 'Podcast lead updated successfully.');
    }

    public function destroy(PodcastLead $podcastLead): RedirectResponse
    {
        $podcastLead->delete();

        return back()->with('success', 'Podcast lead deleted successfully.');
    }
}
