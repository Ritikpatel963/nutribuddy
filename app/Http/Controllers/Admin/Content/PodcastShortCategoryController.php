<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\PodcastShortCategoryRequest;
use App\Models\PodcastShortCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PodcastShortCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.content.podcast-short-categories.index', [
            'categories' => PodcastShortCategory::withCount('shorts')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.content.podcast-short-categories.create', [
            'iconOptions' => PodcastShortCategory::ICON_LABELS,
        ]);
    }

    public function store(PodcastShortCategoryRequest $request): RedirectResponse
    {
        $data = $this->normalizedAttributes($request);
        PodcastShortCategory::create($data);

        return redirect()
            ->route('admin.podcast-short-categories.index')
            ->with('success', 'Short category created successfully.');
    }

    public function edit(PodcastShortCategory $podcastShortCategory): View
    {
        return view('admin.content.podcast-short-categories.edit', [
            'category' => $podcastShortCategory,
            'iconOptions' => PodcastShortCategory::ICON_LABELS,
        ]);
    }

    public function update(
        PodcastShortCategoryRequest $request,
        PodcastShortCategory $podcastShortCategory
    ): RedirectResponse {
        $data = $this->normalizedAttributes($request, $podcastShortCategory->id);
        $podcastShortCategory->update($data);

        return redirect()
            ->route('admin.podcast-short-categories.index')
            ->with('success', 'Short category updated successfully.');
    }

    public function destroy(PodcastShortCategory $podcastShortCategory): RedirectResponse
    {
        $podcastShortCategory->delete();

        return back()->with('success', 'Short category deleted successfully.');
    }

    /**
     * Prepare validated category payload with resolved unique slug and defaults.
     *
     * @return array<string, mixed>
     */
    private function normalizedAttributes(PodcastShortCategoryRequest $request, ?int $ignoreId = null): array
    {
        $data = $request->validated();
        $slugSource = trim((string) ($data['slug'] ?? '')) !== ''
            ? (string) $data['slug']
            : (string) $data['name'];

        return [
            'name' => trim((string) $data['name']),
            'slug' => PodcastShortCategory::resolveUniqueSlug($slugSource, $ignoreId),
            'icon_key' => $data['icon_key'] ?: 'play',
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'status' => $request->boolean('status'),
        ];
    }
}
