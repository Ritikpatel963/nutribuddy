<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Nutrition\ChildDataDeletionRequest;
use App\Models\Nutrition\DietDataAccessLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = AuditLog::with('actor:id,name')->latest('created_at');

        if ($request->filled('actor_id')) {
            $query->where('actor_id', (int) $request->input('actor_id'));
        }

        if ($request->filled('entity')) {
            $query->where('auditable_type', $request->input('entity'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        $logs = $query->paginate(50)->withQueryString();
        $actors = User::where('role', 'admin')->orderBy('name')->get(['id', 'name']);
        $entities = AuditLog::query()->distinct()->orderBy('auditable_type')->pluck('auditable_type');

        return view('admin.system.audit-log.index', compact('logs', 'actors', 'entities'));
    }

    public function dietAccessLogs(Request $request): View
    {
        $query = DietDataAccessLog::query()
            ->with(['actor:id,name,email', 'parentUser:id,name,email'])
            ->latest('created_at')
            ->latest('id');

        if ($request->filled('action')) {
            $query->where('action', $request->string('action'));
        }
        if ($request->filled('actor_guard')) {
            $query->where('actor_guard', $request->string('actor_guard'));
        }
        if ($request->filled('child_id')) {
            $query->where('child_id', (int) $request->input('child_id'));
        }

        $accessLogs = $query->paginate(40)->withQueryString();
        $deletionRequests = ChildDataDeletionRequest::query()
            ->with(['user:id,name,email', 'processedBy:id,name'])
            ->latest('requested_at')
            ->limit(25)
            ->get();

        $actions = DietDataAccessLog::query()->distinct()->orderBy('action')->pluck('action');

        return view('admin.system.audit-log.diet-access', compact('accessLogs', 'deletionRequests', 'actions'));
    }
}
