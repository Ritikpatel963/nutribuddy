<?php

namespace App\Http\Requests\Admin\Content;

use App\Models\PodcastEpisode;
use Illuminate\Foundation\Http\FormRequest;

class PodcastShortRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage content') ?? false;
    }

    public function rules(): array
    {
        return [
            'youtube_url' => [
                'required',
                'url',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && ! PodcastEpisode::extractYoutubeId($value)) {
                        $fail('Please enter a valid YouTube Shorts, watch, embed, live, or youtu.be URL.');
                    }
                },
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:podcast_short_categories,id'],
            'sort_order' => ['nullable', 'integer'],
            'status' => ['nullable', 'boolean'],
        ];
    }
}
