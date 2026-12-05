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

        $leads = PodcastLead::query()
            ->ofType($selectedType)
            ->ofStatus($selectedStatus)
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'total' => PodcastLead::count(),
            'questions' => PodcastLead::where('lead_type', PodcastLead::TYPE_QUESTION)->count(),
            'guests' => PodcastLead::where('lead_type', PodcastLead::TYPE_GUEST)->count(),
            'new' => PodcastLead::where('status', 'new')->count(),
        ];

        return view('admin.administration.podcast-leads.index', [
            'leads' => $leads,
            'counts' => $counts,
            'selectedType' => $selectedType,
            'selectedStatus' => $selectedStatus,
            'types' => PodcastLead::TYPES,
            'statuses' => PodcastLead::STATUSES,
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
