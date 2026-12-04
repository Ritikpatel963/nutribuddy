<?php

namespace App\Http\Requests\Admin\Content;

use App\Models\PodcastShortCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PodcastShortCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage content') ?? false;
    }

    public function rules(): array
    {
        $category = $this->route('podcast_short_category');
        $categoryId = $category instanceof PodcastShortCategory ? $category->id : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'alpha_dash',
                Rule::unique('podcast_short_categories', 'slug')->ignore($categoryId),
            ],
            'icon_key' => ['nullable', 'string', Rule::in(array_keys(PodcastShortCategory::ICON_LABELS))],
            'sort_order' => ['nullable', 'integer'],
            'status' => ['nullable', 'boolean'],
        ];
    }
}
