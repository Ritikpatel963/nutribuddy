<?php

namespace App\Http\Controllers\Admin\CRM;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CRM\UpdateContactLeadRequest;
use App\Models\ContactLead;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactLeadController extends Controller
{
    use \App\Http\Controllers\Admin\ResourceWritesDisabled;
    use \App\Http\Controllers\Admin\ResourceIndexFallbacks;
    public function index(Request $request): View
    {
        $query = ContactLead::with('assignee');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('subject', 'like', "%{$term}%");
            });
        }

        return view('admin.crm.contact-leads.index', [
            'leads' => $query->latest()->paginate(25)->withQueryString(),
            'users' => User::where('role', 'admin')->orderBy('name')->get(['id', 'name']),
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
