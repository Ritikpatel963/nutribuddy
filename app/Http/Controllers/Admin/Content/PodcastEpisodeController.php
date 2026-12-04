<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\PodcastEpisodeRequest;
use App\Models\PodcastEpisode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PodcastEpisodeController extends Controller
{
    public function index(): View
    {
        return view('admin.content.podcasts.index', [
            'episodes' => PodcastEpisode::orderBy('sort_order')->orderByDesc('id')->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.content.podcasts.create');
    }

    public function store(PodcastEpisodeRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = $request->boolean('status');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        unset($data['expert_image'], $data['remove_current_image']);

        if ($request->hasFile('expert_image')) {
            $data['expert_image'] = $request->file('expert_image')->store('podcasts/experts', 'public');
        }

        PodcastEpisode::create($data);

        return redirect()->route('admin.podcasts.index')->with('success', 'Podcast episode created successfully.');
    }

    public function edit(PodcastEpisode $podcast): View
    {
        return view('admin.content.podcasts.edit', ['podcast' => $podcast]);
    }

    public function update(PodcastEpisodeRequest $request, PodcastEpisode $podcast): RedirectResponse
    {
        $data = $request->validated();
        $data['status'] = $request->boolean('status');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        unset($data['expert_image'], $data['remove_current_image']);

        if ($request->hasFile('expert_image')) {
            $this->deleteExpertImage($podcast);
            $data['expert_image'] = $request->file('expert_image')->store('podcasts/experts', 'public');
        } elseif ($request->boolean('remove_current_image')) {
            $this->deleteExpertImage($podcast);
            $data['expert_image'] = null;
        }

        $podcast->update($data);

        return redirect()->route('admin.podcasts.index')->with('success', 'Podcast episode updated successfully.');
    }

    public function destroy(PodcastEpisode $podcast): RedirectResponse
    {
        $this->deleteExpertImage($podcast);
        $podcast->delete();

        return back()->with('success', 'Podcast episode deleted successfully.');
    }

    private function deleteExpertImage(PodcastEpisode $podcast): void
    {
        if ($podcast->expert_image) {
            Storage::disk('public')->delete($podcast->expert_image);
        }
    }
}
