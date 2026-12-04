<?php

namespace App\Http\Requests\Admin\Content;

use App\Models\PodcastEpisode;
use Illuminate\Foundation\Http\FormRequest;

class PodcastEpisodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage content') ?? false;
    }

    public function rules(): array
    {
        return [
            'youtube_url' => [
                'nullable',
                'url',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && ! PodcastEpisode::extractYoutubeId($value)) {
                        $fail('Please enter a valid YouTube watch, short, embed, live, or youtu.be URL.');
                    }
                },
            ],
            'tags' => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'expert_name' => ['nullable', 'string', 'max:255'],
            'expert_designation' => ['nullable', 'string', 'max:255'],
            'expert_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_current_image' => ['nullable', 'boolean'],
            'host_label' => ['nullable', 'string', 'max:255'],
            'host_name' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer'],
            'status' => ['nullable', 'boolean'],
        ];
    }
}
