<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\System\UpdatePageSeoSettingsRequest;
use App\Models\Setting;
use App\Support\PageSeoSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

class PageSeoSettingsController extends Controller
{
    public function index(Request $request, PageSeoSettings $pageSeo): View
    {
        $pages = PageSeoSettings::pages();
        $selectedPage = (string) $request->query('page', 'home');
        if (! array_key_exists($selectedPage, $pages)) {
            $selectedPage = 'home';
        }

        return view('admin.system.settings.page-seo', [
            'pages' => $pages,
            'selectedPage' => $selectedPage,
            'pageSettings' => $pageSeo->forRoute($selectedPage),
        ]);
    }

    public function update(UpdatePageSeoSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $page = $validated['page'];
        unset($validated['page']);

        $clean = collect($validated)
            ->map(fn ($value) => is_string($value) ? trim($value) : $value)
            ->all();

        $settings = Setting::getJson('page_seo', []);
        $settings[$page] = Arr::only($clean, [
            'title', 'description', 'keywords', 'robots', 'canonical_url',
            'og_title', 'og_description', 'og_image_url',
        ]);

        Setting::set('page_seo', json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'seo');

        return redirect()->route('admin.ecommerce.settings.page-seo', ['page' => $page])
            ->with('success', 'Page SEO settings saved.');
    }
}
