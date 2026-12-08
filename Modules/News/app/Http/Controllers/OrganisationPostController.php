<?php

namespace Modules\News\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Management\Models\Organisation;
use Modules\News\Actions\SyncPostPageContent;
use Modules\News\Http\Requests\PublishPost;
use Modules\News\Http\Requests\StorePostContentImageRequest;
use Modules\News\Http\Requests\StorePostRequest;
use Modules\News\Http\Requests\UpdatePostRequest;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Modules\News\PostVideo;

/**
 * The posts tab of an organisation. Everyone sees its published posts; members also see drafts
 * and archived posts, and write and edit them here. A post belongs to the organisation it was
 * written in; it can be placed in that organisation's feeds, and stays in the feeds of others
 * that took it.
 */
class OrganisationPostController extends Controller
{
    /**
     * Drafts and actions need membership with a verified email, as the members-only pages do.
     */
    public function index(Request $request, Organisation $organisation): Response
    {
        $viewer = $request->user()?->hasVerifiedEmail() ? $request->user() : null;
        $isMember = $viewer?->can('view', $organisation) ?? false;

        $posts = Post::query()
            ->ownedBy($organisation)
            ->with(['feeds', 'media'])
            ->when($isMember, fn ($query) => $query->withNotPublished()->withArchived())
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(9)
            ->through(fn (Post $post) => $this->postListItem($post->setRelation('organisation', $organisation), $viewer))
            ->withQueryString();

        return inertia('organisations/posts/index', [
            'posts' => $posts,
            'canCreate' => $viewer?->can('createContent', $organisation) ?? false,
        ]);
    }

    public function create(Organisation $organisation): Response
    {
        return inertia('organisations/posts/edit', [
            'post' => null,
            'availableFeeds' => $this->availableFeeds($organisation),
            'initialContent' => $this->emptyDocument(),
            'can' => ['publish' => false, 'archive' => false],
        ]);
    }

    public function store(StorePostRequest $request, Organisation $organisation, SyncPostPageContent $syncPostPageContent): RedirectResponse
    {
        $post = DB::transaction(function () use ($request, $organisation, $syncPostPageContent): Post {
            $post = new Post;
            $this->fillPost($post, $request->validated());
            $post->organisation()->associate($organisation);
            $post->created_by = $request->user()?->id;
            $post->save();

            $this->syncHeaderMedia($post, $request);
            $this->syncVideo($post, $request);
            $feedIds = $this->syncFeeds($post, $organisation, $request->validated('feed_ids', []));
            $syncPostPageContent->execute($post, $feedIds, $request->validated('content'));

            return $post;
        });

        Inertia::flash('success', 'Der Beitrag wurde erstellt.');

        return redirect()->route('organisations.posts.edit', [$organisation, $post->id]);
    }

    public function edit(Request $request, Organisation $organisation, int $post): Response
    {
        $ownPost = $this->postOf($organisation, $post);
        $ownPost->load([
            'feeds',
            'media',
            'page' => fn ($query) => $query
                ->withNotPublished()
                ->withArchived()
                ->withTrashed()
                ->with(['blocks' => fn ($query) => $query
                    ->withNotPublished()
                    ->withExpired()
                    ->withHidden()
                    ->withTrashed()]),
        ]);

        abort_unless($request->user()->can('update', $ownPost), 403);

        return inertia('organisations/posts/edit', [
            'post' => $this->editablePost($ownPost, $organisation),
            'availableFeeds' => $this->availableFeeds($organisation),
            'initialContent' => $this->postContent($ownPost),
            'can' => [
                'publish' => $request->user()->can('publish', $ownPost),
                'archive' => $request->user()->can('archive', $ownPost),
            ],
        ]);
    }

    public function update(UpdatePostRequest $request, Organisation $organisation, int $post, SyncPostPageContent $syncPostPageContent): RedirectResponse
    {
        $ownPost = $request->ownPost();

        DB::transaction(function () use ($request, $organisation, $ownPost, $syncPostPageContent): void {
            $this->fillPost($ownPost, $request->validated());
            $ownPost->save();

            $this->syncHeaderMedia($ownPost, $request);
            $this->syncVideo($ownPost, $request);
            $feedIds = $this->syncFeeds($ownPost, $organisation, $request->validated('feed_ids', []));
            $syncPostPageContent->execute($ownPost, $feedIds, $request->validated('content'));
        });

        Inertia::flash('success', 'Der Beitrag wurde gespeichert.');

        return back();
    }

    public function storeContentImage(StorePostContentImageRequest $request, Organisation $organisation, int $post): JsonResponse
    {
        $media = $request->ownPost()
            ->addMedia($request->file('image'))
            ->toMediaCollection(Post::CONTENT_IMAGES_COLLECTION);

        return new JsonResponse([
            'id' => $media->id,
            'url' => $media->getFullUrl(),
        ], 201);
    }

    public function publish(PublishPost $request, Organisation $organisation, int $post, SyncPostPageContent $syncPostPageContent): JsonResponse|RedirectResponse
    {
        $ownPost = $request->ownPost();
        $publishedAt = $request->validated('published_at');

        DB::transaction(function () use ($ownPost, $publishedAt, $syncPostPageContent): void {
            $ownPost->scheduleFor($publishedAt ? Carbon::parse($publishedAt) : now());
            $syncPostPageContent->syncPublication($ownPost);
        });

        return $this->done($request, 'Der Veröffentlichungszeitpunkt wurde festgelegt.');
    }

    public function unpublish(Request $request, Organisation $organisation, int $post, SyncPostPageContent $syncPostPageContent): JsonResponse|RedirectResponse
    {
        $ownPost = $this->authorizedPost($request, $organisation, $post, 'publish');

        DB::transaction(function () use ($ownPost, $syncPostPageContent): void {
            $ownPost->unpublish();
            $syncPostPageContent->syncPublication($ownPost);
        });

        return $this->done($request, 'Der Beitrag ist wieder ein Entwurf.');
    }

    public function archive(Request $request, Organisation $organisation, int $post, SyncPostPageContent $syncPostPageContent): JsonResponse|RedirectResponse
    {
        $ownPost = $this->authorizedPost($request, $organisation, $post, 'archive');

        DB::transaction(function () use ($ownPost, $syncPostPageContent): void {
            $ownPost->archive();
            $syncPostPageContent->syncPublication($ownPost);
        });

        return $this->done($request, 'Der Beitrag wurde archiviert.');
    }

    public function unarchive(Request $request, Organisation $organisation, int $post, SyncPostPageContent $syncPostPageContent): JsonResponse|RedirectResponse
    {
        $ownPost = $this->authorizedPost($request, $organisation, $post, 'archive');

        DB::transaction(function () use ($ownPost, $syncPostPageContent): void {
            $ownPost->unArchive();
            $syncPostPageContent->syncPublication($ownPost);
        });

        return $this->done($request, 'Der Beitrag ist nicht mehr archiviert.');
    }

    /**
     * A post of the organisation in the URL, in any state; another organisation's post is not
     * found.
     */
    private function postOf(Organisation $organisation, int $id): Post
    {
        return Post::query()->withNotPublished()->withArchived()->ownedBy($organisation)->findOrFail($id);
    }

    private function authorizedPost(Request $request, Organisation $organisation, int $id, string $ability): Post
    {
        $post = $this->postOf($organisation, $id);

        abort_unless($request->user()->can($ability, $post), 403);

        return $post;
    }

    private function done(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 200);
        }

        Inertia::flash('success', $message);

        return back();
    }

    /**
     * Places the post in the chosen feeds of the organisation, keeping each feed's manual order,
     * and leaves the feeds of other organisations alone. Returns all feeds the post is in.
     *
     * @param  array<int, int|string>  $feedIds
     * @return list<int>
     */
    private function syncFeeds(Post $post, Organisation $organisation, array $feedIds): array
    {
        $current = $post->feeds()->withTrashed()->withPivot('order')->get();
        $existingOrder = $current->mapWithKeys(fn (Feed $feed) => [$feed->id => $feed->publication?->order])->all();
        $chosen = collect($feedIds)->map(fn (int|string $id): int => (int) $id)->unique();

        $dropped = $current->where('organisation_id', $organisation->id)->pluck('id')->diff($chosen)->values()->all();

        if ($dropped !== []) {
            $post->feeds()->detach($dropped);
        }

        $post->feeds()->syncWithoutDetaching(
            $chosen->mapWithKeys(fn (int $id) => [$id => ['order' => $existingOrder[$id] ?? null]])->all()
        );

        return $post->feeds()->withTrashed()->pluck('feeds.id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<int, array{id: int, name: string, identifier: string|null}>
     */
    private function availableFeeds(Organisation $organisation): array
    {
        return Feed::query()
            ->ownedBy($organisation)
            ->orderBy('id')
            ->get()
            ->sortBy(fn (Feed $feed) => mb_strtolower($feed->name ?? ''))
            ->values()
            ->map(fn (Feed $feed) => [
                'id' => $feed->id,
                'name' => $feed->name,
                'identifier' => $feed->identifier,
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function fillPost(Post $post, array $validated): void
    {
        $locale = app()->getLocale();
        $title = (string) $validated['title'];
        $slug = (string) ($validated['slug'] ?? Str::slug($title));

        if ($slug === '') {
            $slug = $post->exists ? 'post-'.$post->id : Str::random(8);
        }

        $post->setTranslation('title', $locale, $title);
        $post->setTranslation('summary', $locale, $validated['summary'] ?? null);
        $post->setTranslation('slug', $locale, $slug);
        $post->setTranslation('external_href', $locale, $validated['external_href'] ?? null);
    }

    private function syncHeaderMedia(Post $post, Request $request): void
    {
        if ($request->boolean('remove_header_image')) {
            $post->clearMediaCollection(Post::HEADER_COLLECTION);
        }

        if ($request->hasFile('header_image')) {
            $post
                ->addMedia($request->file('header_image'))
                ->toMediaCollection(Post::HEADER_COLLECTION);
        }
    }

    /**
     * Stores the video of the post: an uploaded file in the `video` collection, or the URL of
     * a stream hosted elsewhere in `extras.video`. Width, height and duration are measured by
     * the browser of the editor, as the server has no tool to read them from the file.
     */
    private function syncVideo(Post $post, Request $request): void
    {
        $metadata = array_filter([
            'width' => $request->filled('video_width') ? $request->integer('video_width') : null,
            'height' => $request->filled('video_height') ? $request->integer('video_height') : null,
            'duration' => $request->filled('video_duration') ? $request->float('video_duration') : null,
        ], fn (int|float|null $value): bool => $value !== null);

        $extras = $post->extras ?? collect();
        $externalVideo = $extras->get('video');

        if ($request->boolean('remove_video') || $request->hasFile('video') || $request->filled('video_url')) {
            $post->clearMediaCollection(Post::VIDEO_COLLECTION);
        }

        if ($request->boolean('remove_video') || $request->hasFile('video')) {
            $externalVideo = null;
        }

        if ($request->hasFile('video')) {
            $post
                ->addMedia($request->file('video'))
                ->withCustomProperties($metadata)
                ->toMediaCollection(Post::VIDEO_COLLECTION);
        } elseif ($request->filled('video_url')) {
            $url = $request->string('video_url')->toString();
            $previous = $extras->get('video');
            $externalVideo = [
                ...(is_array($previous) && ($previous['url'] ?? null) === $url ? $previous : []),
                'url' => $url,
                ...$metadata,
            ];
        } elseif ($metadata !== [] && ($video = $post->getFirstMedia(Post::VIDEO_COLLECTION)) !== null) {
            foreach ($metadata as $name => $value) {
                $video->setCustomProperty($name, $value);
            }

            $video->save();
        }

        if ($externalVideo !== $extras->get('video')) {
            $externalVideo === null ? $extras->forget('video') : $extras->put('video', $externalVideo);
            $post->extras = $extras;
            $post->save();
        }

        if ($request->boolean('remove_video_poster')) {
            $post->clearMediaCollection(Post::VIDEO_POSTER_COLLECTION);
        }

        if ($request->hasFile('video_poster')) {
            $post
                ->addMedia($request->file('video_poster'))
                ->toMediaCollection(Post::VIDEO_POSTER_COLLECTION);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function postContent(Post $post): array
    {
        $locale = app()->getLocale();
        $block = $post->page?->blocks
            ->whereIn('type', ['tiptap-text', 'tip-tap-text'])
            ->sortBy('order')
            ->first();

        if ($block === null) {
            return $this->emptyDocument();
        }

        $data = $block->getTranslation('data', $locale, false);

        if (! is_array($data) || ! is_array($data['text'] ?? null)) {
            return $this->emptyDocument();
        }

        return $data['text'];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDocument(): array
    {
        return [
            'type' => 'doc',
            'content' => [
                [
                    'type' => 'paragraph',
                ],
            ],
        ];
    }

    /**
     * @return array{source: string, file_name: string|null, url: string, poster_url: string|null, has_poster: bool, width: int|null, height: int|null, duration: float|null}|null
     */
    private function editableVideo(Post $post): ?array
    {
        $video = PostVideo::of($post);

        if ($video === null) {
            return null;
        }

        $file = $post->getFirstMedia(Post::VIDEO_COLLECTION);

        return [
            'source' => $file === null ? 'url' : 'file',
            'file_name' => $file?->file_name,
            'has_poster' => $post->getFirstMedia(Post::VIDEO_POSTER_COLLECTION) !== null,
            'url' => $video->url,
            'poster_url' => $video->posterUrl
                ?? ($post->getFirstMediaUrl(Post::VIDEO_POSTER_COLLECTION) ?: null)
                ?? ($post->getFirstMediaUrl(Post::HEADER_COLLECTION) ?: null),
            'width' => $video->width,
            'height' => $video->height,
            'duration' => $video->duration,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editablePost(Post $post, Organisation $organisation): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'summary' => $post->summary,
            'slug' => $post->slug,
            'external_href' => $post->external_href,
            'page_id' => $post->page_id,
            'published_at' => $post->published_at?->toIso8601String(),
            'archived_at' => $post->archived_at?->toIso8601String(),
            'deleted_at' => $post->deleted_at?->toIso8601String(),
            'is_imported' => $post->extras?->has('rss_identity') ?? false,
            'selected_feed_ids' => $post->feeds->where('organisation_id', $organisation->id)->pluck('id')->values()->all(),
            'media_collections' => $post->toArray()['media_collections'] ?? [],
            'video' => $this->editableVideo($post),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function postListItem(Post $post, ?User $user): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'summary' => $post->summary,
            'published_at' => $post->published_at?->toIso8601String(),
            'archived_at' => $post->archived_at?->toIso8601String(),
            'external_href' => $post->external_href,
            'source_name' => $post->feeds->map(fn (Feed $feed) => $feed->name)->filter()->first(),
            'header_image_url' => $post->getFirstMediaUrl(Post::HEADER_COLLECTION) ?: null,
            'can_edit' => $user?->can('update', $post) ?? false,
        ];
    }
}
