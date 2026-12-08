<?php

namespace App\Services\Nutrition;

use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietDataAccessLog;
use App\Models\NutritionLead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class NutritionAccessService
{
    public function isNutritionistRole(?User $admin): bool
    {
        if ($admin === null) {
            return false;
        }

        return $admin->roles()
            ->where('guard_name', 'admin')
            ->get(['name'])
            ->contains(function ($role): bool {
                $name = strtolower((string) $role->name);

                return str_contains($name, 'nutritionist') || str_contains($name, 'dietitian');
            });
    }

    public function isSuperAdmin(?User $admin): bool
    {
        if ($admin === null) {
            return false;
        }

        if ($admin->hasRole('Super Admin', 'admin')) {
            return true;
        }

        // Supervisors / non-nutritionist admin roles with diet permissions retain full oversight;
        // dedicated Nutritionist / Dietitian roles are strictly scoped to their assigned children.
        return ! $this->isNutritionistRole($admin);
    }

    /** Returns active assignable nutritionists, strictly excluding Super Admins. */
    public function assignableNutritionists(): Collection
    {
        $baseQuery = User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Super Admin')->where('guard_name', 'admin'))
            ->orderBy('name');

        $dedicated = (clone $baseQuery)
            ->whereHas('roles', function ($q): void {
                $q->where('guard_name', 'admin')
                    ->where(function ($nameQuery): void {
                        $nameQuery->whereRaw('LOWER(name) LIKE ?', ['%nutritionist%'])
                            ->orWhereRaw('LOWER(name) LIKE ?', ['%dietitian%']);
                    });
            })
            ->get(['id', 'name']);

        return $dedicated->isNotEmpty()
            ? $dedicated
            : $baseQuery->get(['id', 'name']);
    }

    public function canAdminAccessChild(User $admin, int $childId): bool
    {
        if ($this->isSuperAdmin($admin)) {
            return true;
        }

        return NutritionLead::query()
            ->where('child_id', $childId)
            ->where('assigned_to', $admin->id)
            ->exists();
    }

    public function canAdminAccessAssessment(User $admin, ChildAssessment $assessment): bool
    {
        if ($this->isSuperAdmin($admin)) {
            return true;
        }

        if (! $assessment->child_id) {
            return false;
        }

        return $this->canAdminAccessChild($admin, (int) $assessment->child_id);
    }

    public function scopeSubscriptionQueryToAdmin(Builder $query, User $admin): Builder
    {
        if ($this->isSuperAdmin($admin)) {
            return $query;
        }

        return $query->whereHas('child', function (Builder $childQuery) use ($admin): void {
            $childQuery->whereHas('nutritionLeads', function (Builder $leadQuery) use ($admin): void {
                $leadQuery->where('assigned_to', $admin->id);
            });
        });
    }

    /**
     * Records an append-only audit entry whenever sensitive pediatric diet/health records are viewed, downloaded, exported, or erased.
     *
     * @param  array<string, mixed>  $context
     */
    public function logAccess(
        string $action,
        string $subjectType,
        ?int $subjectId,
        ?int $childId,
        ?int $parentUserId,
        array $context = [],
        ?User $actor = null,
        ?string $guard = null
    ): DietDataAccessLog {
        $resolvedGuard = $guard;
        $resolvedActor = $actor;

        if (! $resolvedActor) {
            if ($admin = Auth::guard('admin')->user()) {
                $resolvedActor = $admin;
                $resolvedGuard ??= 'admin';
            } elseif ($webUser = Auth::guard('web')->user()) {
                $resolvedActor = $webUser;
                $resolvedGuard ??= 'web';
            }
        }

        return DietDataAccessLog::create([
            'actor_id' => $resolvedActor?->id,
            'actor_guard' => $resolvedGuard ?? 'system',
            'actor_name' => $resolvedActor?->name,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'child_id' => $childId,
            'parent_user_id' => $parentUserId,
            'context' => $context ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }
}
