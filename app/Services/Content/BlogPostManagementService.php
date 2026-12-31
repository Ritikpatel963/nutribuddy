<?php

namespace App\Services\Content;

use App\Models\BlogPost;
use App\Support\ImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Keeps blog post persistence and featured image lifecycle in sync. */
class BlogPostManagementService
{
    /** @param array<string, mixed> $data */
    public function create(array $data, ?UploadedFile $featuredImage = null, ?UploadedFile $authorImage = null): BlogPost
    {
        $removeAuthorImage = ! empty($data['remove_author_image']);
        $inheritedAuthorImage = trim((string) ($data['inherited_author_image'] ?? ''));
        $data = $this->prepareAttributes($data);
        $imagePath = $featuredImage ? ImageOptimizer::storeOptimized($featuredImage, 'blog-posts', 'public', 1400, 80) : null;
        $authorImagePath = $authorImage ? ImageOptimizer::storeOptimized($authorImage, 'blog-authors', 'public', 400, 82) : null;

        if (! $authorImagePath && ! $removeAuthorImage && $inheritedAuthorImage !== '') {
            $normalizedInherited = ltrim(str_replace('\\', '/', $inheritedAuthorImage), '/');
            if (Str::startsWith($normalizedInherited, 'blog-authors/')
                && ! str_contains($normalizedInherited, '..')
                && Storage::disk('public')->exists($normalizedInherited)) {
                $ext = pathinfo($normalizedInherited, PATHINFO_EXTENSION) ?: 'jpg';
                $copiedPath = 'blog-authors/'.Str::random(40).'.'.$ext;
                if (Storage::disk('public')->copy($normalizedInherited, $copiedPath)) {
                    $authorImagePath = $copiedPath;
                }
            }
        }

        if ($imagePath) {
            $data['featured_image'] = $imagePath;
        }
        if ($authorImagePath) {
            $data['author_image'] = $authorImagePath;
        }
        unset($data['inherited_author_image'], $data['remove_author_image']);

        try {
            return DB::transaction(fn (): BlogPost => BlogPost::create($data));
        } catch (Throwable $exception) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }
            if ($authorImagePath) {
                Storage::disk('public')->delete($authorImagePath);
            }
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(BlogPost $post, array $data, ?UploadedFile $featuredImage = null, ?UploadedFile $authorImage = null): void
    {
        $removeAuthorImage = ! empty($data['remove_author_image']);
        $data = $this->prepareAttributes($data, $post);
        $newImagePath = $featuredImage ? ImageOptimizer::storeOptimized($featuredImage, 'blog-posts', 'public', 1400, 80) : null;
        $newAuthorImagePath = $authorImage ? ImageOptimizer::storeOptimized($authorImage, 'blog-authors', 'public', 400, 82) : null;
        $previousImagePath = $post->featured_image;
        $previousAuthorImagePath = $post->author_image;

        if ($newImagePath) {
            $data['featured_image'] = $newImagePath;
        } else {
            unset($data['featured_image']);
        }

        if ($newAuthorImagePath) {
            $data['author_image'] = $newAuthorImagePath;
        } elseif ($removeAuthorImage) {
            $data['author_image'] = null;
        } else {
            unset($data['author_image']);
        }

        try {
            DB::transaction(function () use ($post, $data): void {
                BlogPost::query()->whereKey($post->id)->lockForUpdate()->firstOrFail()->update($data);
            });
        } catch (Throwable $exception) {
            if ($newImagePath) {
                Storage::disk('public')->delete($newImagePath);
            }
            if ($newAuthorImagePath) {
                Storage::disk('public')->delete($newAuthorImagePath);
            }
            throw $exception;
        }

        if ($newImagePath && $previousImagePath) {
            Storage::disk('public')->delete($previousImagePath);
        }
        if (($newAuthorImagePath || $removeAuthorImage) && $previousAuthorImagePath) {
            Storage::disk('public')->delete($previousAuthorImagePath);
        }
    }

    public function forceDelete(BlogPost $post): void
    {
        $imagePath = $post->featured_image;
        $authorImagePath = $post->author_image;
        DB::transaction(fn () => $post->forceDelete());

        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }
        if ($authorImagePath) {
            Storage::disk('public')->delete($authorImagePath);
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareAttributes(array $data, ?BlogPost $post = null): array
    {
        unset($data['remove_author_image']);
        $baseSlug = ! empty($data['slug']) ? Str::slug($data['slug']) : Str::slug($data['title'] ?? 'post');
        $slug = $baseSlug;
        $counter = 1;
        while (BlogPost::withTrashed()
            ->where('slug', $slug)
            ->when($post, fn ($q) => $q->where('id', '!=', $post->id))
            ->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }
        $data['slug'] = $slug;

        if (empty($data['author_id'])) {
            $data['author_id'] = auth('admin')->id() ?? auth()->id();
        }

        if (($data['status'] ?? '') === 'published' && empty($data['published_at']) && ! $post?->published_at) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
