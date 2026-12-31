<?php

namespace App\Http\Controllers\Admin\CRM;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Admin\ResourceWritesDisabled;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CRM\UpdateContactLeadRequest;
use App\Models\ContactLead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactLeadController extends Controller
{
    use ResourceIndexFallbacks;
    use ResourceWritesDisabled;

    public function index(Request $request): View
    {
        $summary = ContactLead::query()
            ->selectRaw("COUNT(*) as total, COALESCE(SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END), 0) as new_count, COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress_count, COALESCE(SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END), 0) as closed_count")
            ->first();

        $query = ContactLead::query()->with('assignee:id,name');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('subject', 'like', "%{$term}%");
            });
        }

        if (in_array($request->input('status'), ['new', 'in_progress', 'closed'], true)) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('assigned_to')) {
            if ($request->input('assigned_to') === 'unassigned') {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', (int) $request->input('assigned_to'));
            }
        }

        $allowedPerPage = [10, 15, 25, 50];
        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        return view('admin.crm.contact-leads.index', [
            'leads' => $query->latest()->paginate($perPage)->withQueryString(),
            'users' => User::where('role', 'admin')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'summary' => $summary,
            'perPage' => $perPage,
        ]);
    }

    public function update(UpdateContactLeadRequest $request, ContactLead $contactLead): RedirectResponse
    {
        $contactLead->update($request->validated());

        return back()->with('success', 'Lead updated successfully.');
    }

    public function destroy(ContactLead $contactLead): RedirectResponse
    {
        $contactLead->delete();

        return back()->with('success', 'Lead deleted successfully.');
    }
}
