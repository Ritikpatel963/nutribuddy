<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\BlogPostRequest;
use App\Http\Requests\Admin\Content\BulkDeleteBlogPostsRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\Content\BlogPostManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlogPostController extends Controller
{
    use ResourceIndexFallbacks;

    public function index(Request $request): View
    {
        $query = BlogPost::with(['category', 'author']);

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where('title', 'like', "%{$term}%");
        }

        return view('admin.content.blog-posts.index', [
            'posts' => $query->latest()->paginate(25)->withQueryString(),
            'trashCount' => BlogPost::onlyTrashed()->count(),
            'categories' => BlogCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'users' => User::where('role', 'admin')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        $previousAuthor = BlogPost::query()
            ->where(function ($query): void {
                $query->where(function ($inner): void {
                    $inner->whereNotNull('author_name')->where('author_name', '!=', '');
                })->orWhere(function ($inner): void {
                    $inner->whereNotNull('author_bio')->where('author_bio', '!=', '');
                })->orWhere(function ($inner): void {
                    $inner->whereNotNull('author_image')->where('author_image', '!=', '');
                });
            })
            ->latest('id')
            ->first(['id', 'author_name', 'author_bio', 'author_image']);

        return view('admin.content.blog-posts.create', [
            'categories' => BlogCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'users' => User::where('role', 'admin')->orderBy('name')->get(['id', 'name']),
            'previousAuthor' => $previousAuthor,
        ]);
    }

    public function edit(BlogPost $blogPost): View
    {
        return view('admin.content.blog-posts.edit', [
            'post' => $blogPost,
            'categories' => BlogCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'users' => User::where('role', 'admin')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function trash(Request $request): View
    {
        $query = BlogPost::onlyTrashed()->with(['category', 'author']);

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where('title', 'like', "%{$term}%");
        }

        return view('admin.content.blog-posts.trash', [
            'posts' => $query->latest('deleted_at')->paginate(25)->withQueryString(),
            'activeCount' => BlogPost::count(),
        ]);
    }

    public function store(BlogPostRequest $request, BlogPostManagementService $posts): RedirectResponse
    {
        $posts->create($request->validated(), $request->file('featured_image'), $request->file('author_image'));

        return redirect()->route('admin.ecommerce.blog-posts.index')->with('success', 'Blog post created successfully.');
    }

    public function update(BlogPostRequest $request, BlogPost $blogPost, BlogPostManagementService $posts): RedirectResponse
    {
        $posts->update($blogPost, $request->validated(), $request->file('featured_image'), $request->file('author_image'));

        return back()->with('success', 'Blog post updated successfully.');
    }

    public function destroy(BlogPost $blogPost): RedirectResponse
    {
        $blogPost->delete();

        return back()->with('success', 'Blog post moved to trash successfully.');
    }

    public function restore(int $blogPost): RedirectResponse
    {
        $trashedPost = BlogPost::onlyTrashed()->findOrFail($blogPost);
        $trashedPost->restore();

        return back()->with('success', 'Blog post restored successfully.');
    }

    public function forceDestroy(int $blogPost, BlogPostManagementService $posts): RedirectResponse
    {
        $trashedPost = BlogPost::onlyTrashed()->findOrFail($blogPost);
        $posts->forceDelete($trashedPost);

        return back()->with('success', 'Blog post permanently deleted successfully.');
    }

    public function bulkForceDestroy(BulkDeleteBlogPostsRequest $request, BlogPostManagementService $postManagement): RedirectResponse
    {
        $validated = $request->validated();

        $posts = BlogPost::onlyTrashed()
            ->whereIn('id', $validated['post_ids'])
            ->get();

        foreach ($posts as $post) {
            $postManagement->forceDelete($post);
        }

        return back()->with('success', $posts->count().' blog post(s) permanently deleted successfully.');
    }
}
