@php
    $adminUser = auth('admin')->user();
    $isUnrestrictedDietAdmin = app(\App\Services\Nutrition\NutritionAccessService::class)->isSuperAdmin($adminUser);
    $canViewDiet = $adminUser?->can('view diet chart') ?? false;
    $canManageDiet = $adminUser?->can('manage diet chart') ?? false;

    $navItems = [
        [
            'label' => 'Review Queue',
            'route' => 'admin.nutrition.lead-queue.index',
            'active' => request()->routeIs('admin.nutrition.lead-queue.*'),
            'icon' => 'ri-stethoscope-line',
            'visible' => $canManageDiet,
        ],
        [
            'label' => 'Lead Assignment',
            'route' => 'admin.nutrition.leads.index',
            'active' => request()->routeIs('admin.nutrition.leads.*'),
            'icon' => 'ri-user-add-line',
            'visible' => $canManageDiet && $isUnrestrictedDietAdmin,
        ],
        [
            'label' => 'Diet Subscriptions',
            'route' => 'admin.nutrition.diet-subscriptions.index',
            'active' => request()->routeIs('admin.nutrition.diet-subscriptions.*'),
            'icon' => 'ri-vip-crown-2-line',
            'visible' => $canViewDiet,
        ],
        [
            'label' => 'Diet Plans',
            'route' => 'admin.ecommerce.diet-plans.index',
            'active' => request()->routeIs('admin.ecommerce.diet-plans.*'),
            'icon' => 'ri-clipboard-line',
            'visible' => $canViewDiet,
        ],
        [
            'label' => 'Master Foods',
            'route' => 'admin.nutrition.foods.index',
            'active' => request()->routeIs('admin.nutrition.foods.*'),
            'icon' => 'ri-restaurant-2-line',
            'visible' => $canViewDiet,
        ],
        [
            'label' => 'Questions',
            'route' => 'admin.nutrition.questions.index',
            'active' => request()->routeIs('admin.nutrition.questions.*'),
            'icon' => 'ri-questionnaire-line',
            'visible' => $canViewDiet,
        ],
        [
            'label' => 'Engine Rules',
            'route' => 'admin.nutrition.diet-rules.index',
            'active' => request()->routeIs('admin.nutrition.diet-rules.*'),
            'icon' => 'ri-shield-check-line',
            'visible' => $canViewDiet,
        ],
    ];
@endphp

<div class="nb-nutrition-subnav mb-20">
    <style>
        .nb-nutrition-subnav {
            display: flex;
            flex-wrap: wrap;
            gap: .45rem;
            padding: .5rem;
            border-radius: 14px;
            background: #f8faf9;
            border: 1px solid #e2ebe6;
        }
        .nb-nutrition-pill {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            padding: .5rem .9rem;
            border-radius: 10px;
            font-size: .83rem;
            font-weight: 600;
            color: #496056;
            text-decoration: none;
            transition: background-color .15s ease, color .15s ease, box-shadow .15s ease;
        }
        .nb-nutrition-pill:hover {
            background: #ecf5f0;
            color: #174938;
        }
        .nb-nutrition-pill.is-active {
            background: #2f5d3a;
            color: #fff;
            box-shadow: 0 3px 10px rgba(47, 93, 58, .22);
        }
    </style>
    @foreach ($navItems as $item)
        @if ($item['visible'])
            <a href="{{ route($item['route']) }}" class="nb-nutrition-pill {{ $item['active'] ? 'is-active' : '' }}">
                <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
            </a>
        @endif
    @endforeach
</div>
