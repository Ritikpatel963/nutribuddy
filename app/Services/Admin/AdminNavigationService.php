<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\Gate;

class AdminNavigationService
{
    /**
     * Build permission-filtered sidebar groups with active route states resolved.
     *
     * @return array<int, array<string, mixed>>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->definitions() as $group) {
            $visibleItems = [];

            foreach ($group['items'] as $item) {
                if (! $this->allowed($item['permissions'] ?? [])) {
                    continue;
                }

                if (isset($item['children'])) {
                    $visibleChildren = [];

                    foreach ($item['children'] as $child) {
                        if (! $this->allowed($child['permissions'] ?? [])) {
                            continue;
                        }

                        $child['active'] = $this->matches($child['active_routes'] ?? [$child['route']]);
                        $child['url'] = route($child['route']);
                        $visibleChildren[] = $child;
                    }

                    if ($visibleChildren === []) {
                        continue;
                    }

                    $item['children'] = $visibleChildren;
                    $item['active'] = collect($visibleChildren)->contains('active', true);
                    $visibleItems[] = $item;
                } else {
                    $item['active'] = $this->matches($item['active_routes'] ?? [$item['route']]);
                    $item['url'] = route($item['route']);
                    $visibleItems[] = $item;
                }
            }

            if ($visibleItems !== []) {
                $groups[] = [
                    'title' => $group['title'],
                    'items' => $visibleItems,
                ];
            }
        }

        return $groups;
    }

    /**
     * Return flat list of permitted navigation targets for navbar Ctrl+K quick jump.
     *
     * @return array<int, array{label: string, section: string, url: string}>
     */
    public function quickJumpItems(): array
    {
        $items = [];

        foreach ($this->groups() as $group) {
            foreach ($group['items'] as $item) {
                if (isset($item['children'])) {
                    foreach ($item['children'] as $child) {
                        $items[] = [
                            'label' => $child['label'],
                            'section' => $item['label'],
                            'url' => $child['url'],
                        ];
                    }
                } else {
                    $items[] = [
                        'label' => $item['label'],
                        'section' => $group['title'],
                        'url' => $item['url'],
                    ];
                }
            }
        }

        return $items;
    }

    private function allowed(array $permissions): bool
    {
        if ($permissions === []) {
            return true;
        }

        return Gate::any($permissions);
    }

    private function matches(array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (request()->routeIs($pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function definitions(): array
    {
        return [
            [
                'title' => 'Overview',
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'icon' => 'solar:home-smile-angle-outline',
                        'route' => 'admin.index',
                        'active_routes' => ['admin.index'],
                        'permissions' => [],
                    ],
                    [
                        'label' => 'Analytics',
                        'icon' => 'solar:chart-2-outline',
                        'route' => 'admin.analytics',
                        'active_routes' => ['admin.analytics', 'admin.analytics.*'],
                        'permissions' => ['view analytics', 'manage analytics'],
                    ],
                ],
            ],
            [
                'title' => 'Commerce',
                'items' => [
                    [
                        'label' => 'Orders & Sales',
                        'icon' => 'solar:cart-large-minimalistic-outline',
                        'permissions' => ['view orders', 'manage orders'],
                        'children' => [
                            [
                                'label' => 'Orders',
                                'route' => 'admin.ecommerce.orders.index',
                                'active_routes' => ['admin.ecommerce.orders.*'],
                                'dot' => 'text-success-main',
                                'section' => 'Fulfillment',
                            ],
                            [
                                'label' => 'Product Subscriptions',
                                'route' => 'admin.ecommerce.product-subscriptions.index',
                                'active_routes' => ['admin.ecommerce.product-subscriptions.*'],
                                'dot' => 'text-primary-600',
                                'section' => 'Fulfillment',
                            ],
                            [
                                'label' => 'Invoices',
                                'route' => 'admin.ecommerce.invoices.index',
                                'active_routes' => ['admin.ecommerce.invoices.*'],
                                'dot' => 'text-info-main',
                                'section' => 'Fulfillment',
                            ],
                            [
                                'label' => 'Returns & Refunds',
                                'route' => 'admin.ecommerce.order-returns.index',
                                'active_routes' => ['admin.ecommerce.order-returns.*'],
                                'dot' => 'text-danger-main',
                                'section' => 'Refunds',
                            ],
                            [
                                'label' => 'Refund API Logs',
                                'route' => 'admin.ecommerce.refund-logs.index',
                                'active_routes' => ['admin.ecommerce.refund-logs.*'],
                                'dot' => 'text-warning-main',
                                'section' => 'Refunds',
                            ],
                        ],
                    ],
                    [
                        'label' => 'Catalog & Inventory',
                        'icon' => 'solar:box-outline',
                        'permissions' => ['view products', 'manage products'],
                        'children' => [
                            [
                                'label' => 'Products',
                                'route' => 'admin.ecommerce.products.index',
                                'active_routes' => [
                                    'admin.ecommerce.products.index',
                                    'admin.ecommerce.products.create',
                                    'admin.ecommerce.products.edit',
                                    'admin.ecommerce.products.show',
                                    'admin.ecommerce.products.preview',
                                    'admin.ecommerce.products.problem-solution.*',
                                ],
                                'dot' => 'text-warning-main',
                                'section' => 'Catalog',
                            ],
                            [
                                'label' => 'Combo Packs',
                                'route' => 'admin.ecommerce.combos.index',
                                'active_routes' => ['admin.ecommerce.combos.*'],
                                'dot' => 'text-success-main',
                                'section' => 'Catalog',
                            ],
                            [
                                'label' => 'Variants',
                                'route' => 'admin.ecommerce.variants.index',
                                'active_routes' => ['admin.ecommerce.variants.*'],
                                'dot' => 'text-info-main',
                                'section' => 'Catalog',
                            ],
                            [
                                'label' => 'Inventory & Batches',
                                'route' => 'admin.ecommerce.inventory.index',
                                'active_routes' => ['admin.ecommerce.inventory.*'],
                                'dot' => 'text-primary-600',
                                'section' => 'Catalog',
                            ],
                            [
                                'label' => 'Product Trash',
                                'route' => 'admin.ecommerce.products.trash',
                                'active_routes' => ['admin.ecommerce.products.trash'],
                                'dot' => 'text-danger-main',
                                'section' => 'Catalog',
                            ],
                            [
                                'label' => 'Categories',
                                'route' => 'admin.ecommerce.categories.index',
                                'active_routes' => ['admin.ecommerce.categories.*'],
                                'dot' => 'text-primary-600',
                                'section' => 'Structure',
                            ],
                            [
                                'label' => 'Attributes',
                                'route' => 'admin.ecommerce.attributes.index',
                                'active_routes' => ['admin.ecommerce.attributes.*'],
                                'dot' => 'text-info-main',
                                'section' => 'Structure',
                            ],
                            [
                                'label' => 'Ingredients',
                                'route' => 'admin.ecommerce.ingredients.index',
                                'active_routes' => ['admin.ecommerce.ingredients.*'],
                                'dot' => 'text-danger-main',
                                'section' => 'Structure',
                            ],
                            [
                                'label' => 'Ingredient Categories',
                                'route' => 'admin.ecommerce.ingredient-categories.index',
                                'active_routes' => ['admin.ecommerce.ingredient-categories.*'],
                                'dot' => 'text-success-main',
                                'section' => 'Structure',
                            ],
                        ],
                    ],
                    [
                        'label' => 'Customers & CRM',
                        'icon' => 'solar:users-group-two-rounded-outline',
                        'permissions' => [
                            'view customers', 'manage customers',
                            'view promotions', 'manage promotions',
                            'view administration', 'manage administration',
                        ],
                        'children' => [
                            [
                                'label' => 'Customers',
                                'route' => 'admin.ecommerce.customers.index',
                                'active_routes' => ['admin.ecommerce.customers.*'],
                                'permissions' => ['view customers', 'manage customers'],
                                'dot' => 'text-info-600',
                                'section' => 'Accounts',
                            ],
                            [
                                'label' => 'Support Tickets',
                                'route' => 'admin.ecommerce.support-tickets.index',
                                'active_routes' => ['admin.ecommerce.support-tickets.*'],
                                'permissions' => ['view customers', 'manage customers'],
                                'dot' => 'text-pink',
                                'section' => 'Accounts',
                            ],
                            [
                                'label' => 'Contact Leads',
                                'route' => 'admin.ecommerce.contact-leads.index',
                                'active_routes' => ['admin.ecommerce.contact-leads.*'],
                                'permissions' => ['view promotions', 'manage promotions'],
                                'dot' => 'text-orange',
                                'section' => 'Leads',
                            ],
                            [
                                'label' => 'Podcast Leads',
                                'route' => 'admin.ecommerce.podcast-leads.index',
                                'active_routes' => ['admin.ecommerce.podcast-leads.*'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-purple',
                                'section' => 'Leads',
                            ],
                            [
                                'label' => 'Newsletter',
                                'route' => 'admin.ecommerce.newsletter.index',
                                'active_routes' => ['admin.ecommerce.newsletter.*'],
                                'permissions' => ['view promotions', 'manage promotions'],
                                'dot' => 'text-cyan',
                                'section' => 'Leads',
                            ],
                        ],
                    ],
                    [
                        'label' => 'Marketing & Loyalty',
                        'icon' => 'solar:medal-ribbon-star-outline',
                        'permissions' => ['view promotions', 'manage promotions', 'view loyalty', 'manage loyalty'],
                        'children' => [
                            [
                                'label' => 'Coupons',
                                'route' => 'admin.ecommerce.coupons.index',
                                'active_routes' => ['admin.ecommerce.coupons.index', 'admin.ecommerce.coupons.create', 'admin.ecommerce.coupons.edit', 'admin.ecommerce.coupons.show'],
                                'permissions' => ['view promotions', 'manage promotions'],
                                'dot' => 'text-danger-main',
                                'section' => 'Promotions',
                            ],
                            [
                                'label' => 'Coupon Analytics',
                                'route' => 'admin.ecommerce.coupons.report',
                                'active_routes' => ['admin.ecommerce.coupons.report'],
                                'permissions' => ['view promotions', 'manage promotions'],
                                'dot' => 'text-info-main',
                                'section' => 'Promotions',
                            ],
                            [
                                'label' => 'Coin Settings',
                                'route' => 'admin.ecommerce.loyalty.settings',
                                'active_routes' => ['admin.ecommerce.loyalty.settings'],
                                'permissions' => ['view loyalty', 'manage loyalty'],
                                'dot' => 'text-primary-600',
                                'section' => 'Loyalty',
                            ],
                            [
                                'label' => 'Coins Ledger',
                                'route' => 'admin.ecommerce.loyalty.transactions',
                                'active_routes' => ['admin.ecommerce.loyalty.transactions'],
                                'permissions' => ['view loyalty', 'manage loyalty'],
                                'dot' => 'text-warning-main',
                                'section' => 'Loyalty',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Clinical & Content',
                'items' => [
                    [
                        'label' => 'Diet Chart',
                        'icon' => 'solar:health-outline',
                        'permissions' => ['view diet chart', 'manage diet chart'],
                        'children' => [
                            [
                                'label' => 'Nutrition Leads',
                                'route' => 'admin.nutrition.leads.index',
                                'active_routes' => ['admin.nutrition.leads.*'],
                                'permissions' => ['manage diet chart'],
                                'dot' => 'text-danger-main',
                                'section' => 'Workflow',
                            ],
                            [
                                'label' => 'Diet Chart Queue',
                                'route' => 'admin.nutrition.lead-queue.index',
                                'active_routes' => ['admin.nutrition.lead-queue.*'],
                                'permissions' => ['manage diet chart'],
                                'dot' => 'text-info-main',
                                'section' => 'Workflow',
                            ],
                            [
                                'label' => 'Diet Subscriptions',
                                'route' => 'admin.nutrition.diet-subscriptions.index',
                                'active_routes' => ['admin.nutrition.diet-subscriptions.*'],
                                'dot' => 'text-success-main',
                                'section' => 'Workflow',
                            ],
                            [
                                'label' => 'Diet Plans',
                                'route' => 'admin.ecommerce.diet-plans.index',
                                'active_routes' => ['admin.ecommerce.diet-plans.*'],
                                'dot' => 'text-pink',
                                'section' => 'Configuration',
                            ],
                            [
                                'label' => 'Diet Questions',
                                'route' => 'admin.nutrition.questions.index',
                                'active_routes' => ['admin.nutrition.questions.*'],
                                'dot' => 'text-primary-600',
                                'section' => 'Configuration',
                            ],
                            [
                                'label' => 'Master Food Data',
                                'route' => 'admin.nutrition.foods.index',
                                'active_routes' => ['admin.nutrition.foods.*'],
                                'dot' => 'text-warning-main',
                                'section' => 'Configuration',
                            ],
                            [
                                'label' => 'Diet Rules',
                                'route' => 'admin.nutrition.diet-rules.index',
                                'active_routes' => ['admin.nutrition.diet-rules.*'],
                                'dot' => 'text-lilac-600',
                                'section' => 'Configuration',
                            ],
                        ],
                    ],
                    [
                        'label' => 'Assessment Questions',
                        'icon' => 'solar:clipboard-list-outline',
                        'route' => 'admin.assessment.questions.index',
                        'active_routes' => ['admin.assessment.questions.*'],
                        'permissions' => ['view assessment', 'manage assessment'],
                    ],
                    [
                        'label' => 'Content & Reviews',
                        'icon' => 'solar:document-text-outline',
                        'permissions' => ['view content', 'manage content', 'view moderation', 'manage moderation'],
                        'children' => [
                            [
                                'label' => 'Product Reviews',
                                'route' => 'admin.ecommerce.reviews.index',
                                'active_routes' => ['admin.ecommerce.reviews.*'],
                                'permissions' => ['view moderation', 'manage moderation'],
                                'dot' => 'text-warning-main',
                                'section' => 'Reviews',
                            ],
                            [
                                'label' => 'Video Reviews',
                                'route' => 'admin.ecommerce.video-reviews.index',
                                'active_routes' => ['admin.ecommerce.video-reviews.*'],
                                'permissions' => ['view moderation', 'manage moderation'],
                                'dot' => 'text-danger-main',
                                'section' => 'Reviews',
                            ],
                            [
                                'label' => 'Blog Posts',
                                'route' => 'admin.ecommerce.blog-posts.index',
                                'active_routes' => ['admin.ecommerce.blog-posts.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-warning-main',
                                'section' => 'Blog & Site',
                            ],
                            [
                                'label' => 'Blog Categories',
                                'route' => 'admin.ecommerce.blog-categories.index',
                                'active_routes' => ['admin.ecommerce.blog-categories.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-primary-600',
                                'section' => 'Blog & Site',
                            ],
                            [
                                'label' => 'Home Popup',
                                'route' => 'admin.home-popup.edit',
                                'active_routes' => ['admin.home-popup.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-success-main',
                                'section' => 'Blog & Site',
                            ],
                            [
                                'label' => 'Podcasts',
                                'route' => 'admin.podcasts.index',
                                'active_routes' => ['admin.podcasts.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-purple',
                                'section' => 'Podcast',
                            ],
                            [
                                'label' => 'Podcast Shorts',
                                'route' => 'admin.podcast-shorts.index',
                                'active_routes' => ['admin.podcast-shorts.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-pink',
                                'section' => 'Podcast',
                            ],
                            [
                                'label' => 'Short Categories',
                                'route' => 'admin.podcast-short-categories.index',
                                'active_routes' => ['admin.podcast-short-categories.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-success-main',
                                'section' => 'Podcast',
                            ],
                            [
                                'label' => 'Pediatricians Say',
                                'route' => 'admin.expert-endorsements.index',
                                'active_routes' => ['admin.expert-endorsements.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-pink',
                                'section' => 'Experts',
                            ],
                            [
                                'label' => 'Expert Thoughts',
                                'route' => 'admin.expert-thoughts.index',
                                'active_routes' => ['admin.expert-thoughts.*'],
                                'permissions' => ['view content', 'manage content'],
                                'dot' => 'text-info-main',
                                'section' => 'Experts',
                            ],
                        ],
                    ],
                ],
            ],
            [
                'title' => 'Store & System',
                'items' => [
                    [
                        'label' => 'Store & Finance',
                        'icon' => 'solar:tuning-square-2-outline',
                        'permissions' => ['view products', 'manage products', 'view administration', 'manage administration'],
                        'children' => [
                            [
                                'label' => 'Tax Rates & GST',
                                'route' => 'admin.ecommerce.tax-rates.index',
                                'active_routes' => ['admin.ecommerce.tax-rates.*'],
                                'permissions' => ['view products', 'manage products'],
                                'dot' => 'text-info-main',
                                'section' => 'Finance & Payments',
                            ],
                            [
                                'label' => 'Invoice & Company',
                                'route' => 'admin.ecommerce.settings.invoice',
                                'active_routes' => ['admin.ecommerce.settings.invoice'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-primary-600',
                                'section' => 'Finance & Payments',
                            ],
                            [
                                'label' => 'Payment Gateways',
                                'route' => 'admin.ecommerce.settings.payment-gateways',
                                'active_routes' => ['admin.ecommerce.settings.payment-gateways'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-warning',
                                'section' => 'Finance & Payments',
                            ],
                            [
                                'label' => 'General & SEO',
                                'route' => 'admin.ecommerce.settings.general',
                                'active_routes' => ['admin.ecommerce.settings.general'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-success',
                                'section' => 'Site & SEO',
                            ],
                            [
                                'label' => 'Page SEO',
                                'route' => 'admin.ecommerce.settings.page-seo',
                                'active_routes' => ['admin.ecommerce.settings.page-seo'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-info-main',
                                'section' => 'Site & SEO',
                            ],
                            [
                                'label' => 'Header & Footer',
                                'route' => 'admin.ecommerce.side-section.index',
                                'active_routes' => ['admin.ecommerce.side-section.*'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-info-600',
                                'section' => 'Site & SEO',
                            ],
                            [
                                'label' => 'Auth Settings',
                                'route' => 'admin.ecommerce.settings.auth',
                                'active_routes' => ['admin.ecommerce.settings.auth'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-purple',
                                'section' => 'Auth & Messaging',
                            ],
                            [
                                'label' => 'Order Messages',
                                'route' => 'admin.system.notification-templates.index',
                                'active_routes' => ['admin.system.notification-templates.*'],
                                'permissions' => ['manage administration'],
                                'dot' => 'text-success-main',
                                'section' => 'Auth & Messaging',
                            ],
                            [
                                'label' => 'Notifications',
                                'route' => 'admin.ecommerce.notifications.index',
                                'active_routes' => ['admin.ecommerce.notifications.*'],
                                'permissions' => ['view administration', 'manage administration'],
                                'dot' => 'text-primary-600',
                                'section' => 'Auth & Messaging',
                            ],
                        ],
                    ],
                    [
                        'label' => 'Security & Access',
                        'icon' => 'solar:shield-user-outline',
                        'permissions' => [],
                        'children' => [
                            [
                                'label' => 'Access Control',
                                'route' => 'admin.access-control.index',
                                'active_routes' => ['admin.access-control.*'],
                                'permissions' => ['view users', 'manage users', 'view roles', 'manage roles'],
                                'dot' => 'text-primary-600',
                            ],
                            [
                                'label' => 'Audit Log',
                                'route' => 'admin.system.audit-log.index',
                                'active_routes' => ['admin.system.audit-log.*'],
                                'permissions' => ['view audit log'],
                                'dot' => 'text-warning-main',
                            ],
                            [
                                'label' => '2FA Settings',
                                'route' => 'admin.2fa.setup',
                                'active_routes' => ['admin.2fa.*'],
                                'permissions' => [],
                                'dot' => 'text-success-main',
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
