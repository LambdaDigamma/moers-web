<?php

namespace Modules\News\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Response;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

/**
 * The public news pages. Posts are written in the CMS (Cms\CmsPostController).
 */
class PostController extends Controller
{
    public function index(Request $request): Response
    {
        $posts = Post::query()
            ->with(['feeds', 'media'])
            ->when($request->user()?->isAdmin() ?? false, fn ($query) => $query->withNotPublished())
            ->orderByDesc('published_at')
            ->paginate(9)
            ->through(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'summary' => $post->summary,
                'published_at' => $post->published_at?->toIso8601String(),
                'external_href' => $post->external_href,
                'source_name' => $post->feeds->map(fn (Feed $feed) => $feed->name)->filter()->first(),
                'header_image_url' => $post->getFirstMediaUrl(Post::HEADER_COLLECTION) ?: null,
                'canManage' => $request->user()?->isAdmin() ?? false,
            ])
            ->withQueryString();

        return inertia('news/index', [
            'posts' => $posts,
            'canManageNews' => $request->user()?->isAdmin() ?? false,
        ]);
    }

    public function show(Request $request, Post $anypost): Response
    {
        $canManageNews = $request->user()?->isAdmin() ?? false;

        if (! $canManageNews && (! $anypost->isPublished() || $anypost->archived_at !== null)) {
            abort(404);
        }

        return inertia('news/show', [
            'post' => [
                'id' => $anypost->id,
                'title' => $anypost->title,
                'summary' => $anypost->summary,
                'published_at' => $anypost->published_at?->toIso8601String(),
                'external_href' => $anypost->external_href,
                'canManage' => $canManageNews,
            ],
        ]);
    }
}
