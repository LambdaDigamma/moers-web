<?php

namespace Modules\News\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Response;
use Modules\Festival\Content\ContentBlocks;
use Modules\Festival\Http\Resources\ImageResource;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

/**
 * The public news pages: published posts only. A viewer with a verified email who may edit a
 * post gets a link to it in its organisation's posts tab (OrganisationPostController), and may
 * open its draft here.
 */
class PostController extends Controller
{
    public function index(Request $request): Response
    {
        $viewer = $this->verifiedViewer($request);
        $viewer?->load('memberships');

        $posts = Post::query()
            ->with(['feeds', 'media', 'organisation'])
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
                'edit_url' => $this->editUrl($post, $viewer),
            ])
            ->withQueryString();

        return inertia('news/index', [
            'posts' => $posts,
        ]);
    }

    public function show(Request $request, Post $anypost): Response
    {
        $editUrl = $this->editUrl($anypost, $this->verifiedViewer($request));

        if ($editUrl === null && (! $anypost->isPublished() || $anypost->archived_at !== null)) {
            abort(404);
        }

        $anypost->load(['feeds', 'media', ...ContentBlocks::PAGE_RELATIONS]);
        $blocks = ContentBlocks::forPost($anypost);
        $summary = trim((string) $anypost->summary);
        $hasOwnBody = $blocks !== ContentBlocks::forPost((clone $anypost)->setRelation('page', null));
        $bodyRepeatsSummary = trim((string) data_get($blocks, '0.text.content.0.content.0.text')) === $summary;

        return inertia('news/show', [
            'post' => [
                'id' => $anypost->id,
                'title' => $anypost->title,
                'summary' => $anypost->summary,
                'published_at' => $anypost->published_at?->toIso8601String(),
                'external_href' => $anypost->external_href,
                'lead' => $hasOwnBody && ! $bodyRepeatsSummary && $summary !== '' ? $summary : null,
                'source_name' => $anypost->feeds->map(fn (Feed $feed) => $feed->name)->filter()->first() ?? $anypost->organisation?->name,
                ...$this->asJson([
                    'header_image' => ImageResource::fromMedia($anypost->getFirstMedia(Post::HEADER_COLLECTION)),
                    'blocks' => $blocks,
                ]),
                'edit_url' => $editUrl,
            ],
        ]);
    }

    /**
     * The values as the apps' API serves them. Inertia would wrap each image resource in `data`.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function asJson(array $values): array
    {
        return json_decode(json_encode($values, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    private function verifiedViewer(Request $request): ?User
    {
        return $request->user()?->hasVerifiedEmail() ? $request->user() : null;
    }

    private function editUrl(Post $post, ?User $user): ?string
    {
        if ($post->organisation === null || ! ($user?->can('update', $post) ?? false)) {
            return null;
        }

        return route('organisations.posts.edit', [$post->organisation->slug, $post->id]);
    }
}
