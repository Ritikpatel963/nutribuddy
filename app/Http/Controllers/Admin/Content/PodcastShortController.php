<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\PodcastShortRequest;
use App\Models\PodcastShort;
use App\Models\PodcastShortCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PodcastShortController extends Controller
{
    public function index(): View
    {
        return view('admin.content.podcast-shorts.index', [
            'shorts' => PodcastShort::with(['categories' => fn ($q) => $q->orderBy('sort_order')->orderBy('name')])
                ->orderBy('sort_order')
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.content.podcast-shorts.create', [
            'categories' => PodcastShortCategory::orderBy('sort_order')->orderBy('name')->get(),
            'selectedCategoryIds' => [],
        ]);
    }

    public function store(PodcastShortRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $categoryIds = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));

        DB::transaction(function () use ($request, $data, $categoryIds): void {
            $short = PodcastShort::create([
                'youtube_url' => trim((string) $data['youtube_url']),
                'title' => isset($data['title']) && trim((string) $data['title']) !== '' ? trim((string) $data['title']) : null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'status' => $request->boolean('status'),
            ]);

            $short->categories()->sync($categoryIds);
        });

        return redirect()
            ->route('admin.podcast-shorts.index')
            ->with('success', 'Podcast short created successfully.');
    }

    public function edit(PodcastShort $podcastShort): View
    {
        return view('admin.content.podcast-shorts.edit', [
            'short' => $podcastShort,
            'categories' => PodcastShortCategory::orderBy('sort_order')->orderBy('name')->get(),
            'selectedCategoryIds' => $podcastShort->categories()->pluck('podcast_short_categories.id')->all(),
        ]);
    }

    public function update(PodcastShortRequest $request, PodcastShort $podcastShort): RedirectResponse
    {
        $data = $request->validated();
        $categoryIds = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));

        DB::transaction(function () use ($request, $podcastShort, $data, $categoryIds): void {
            $podcastShort->update([
                'youtube_url' => trim((string) $data['youtube_url']),
                'title' => isset($data['title']) && trim((string) $data['title']) !== '' ? trim((string) $data['title']) : null,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'status' => $request->boolean('status'),
            ]);

            $podcastShort->categories()->sync($categoryIds);
        });

        return redirect()
            ->route('admin.podcast-shorts.index')
            ->with('success', 'Podcast short updated successfully.');
    }

    public function destroy(PodcastShort $podcastShort): RedirectResponse
    {
        $podcastShort->delete();

        return back()->with('success', 'Podcast short deleted successfully.');
    }
}
