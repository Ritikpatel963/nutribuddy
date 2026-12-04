<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Models\PodcastEpisode;
use App\Models\PodcastShort;
use App\Models\PodcastShortCategory;
use Illuminate\View\View;

class BroadcastController extends Controller
{
    public function index(): View
    {
        $podcastEpisodes = PodcastEpisode::active()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        $shortCategories = PodcastShortCategory::active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $podcastShorts = PodcastShort::active()
            ->with(['categories' => fn ($q) => $q->active()->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        return view('frontend.storefront.pages.broadcast', [
            'latestPodcastEpisode' => $podcastEpisodes->first(),
            'podcastEpisodes' => $podcastEpisodes,
            'shortCategories' => $shortCategories,
            'podcastShorts' => $podcastShorts,
        ]);
    }
}
