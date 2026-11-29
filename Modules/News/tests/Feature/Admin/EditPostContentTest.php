<?php

use App\Models\Page;
use App\Models\PageBlock;
use Database\Factories\UserFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    actingAs(UserFactory::new()->admin()->create());
});

it('reads the first body block in page order for the editor locale', function (string $type, string $locale, ?int $order) {
    app()->setLocale($locale);

    $documents = [
        'de' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Deutscher Text.']]]]],
        'en' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'English text.']]]]],
    ];
    $page = Page::factory()->notPublished()->create();
    $post = Post::factory()->notPublished()->create(['page_id' => $page->id]);

    PageBlock::factory()->for($page)->create([
        'type' => $type === 'tiptap-text' ? 'tip-tap-text' : 'tiptap-text',
        'order' => 20,
        'data' => [$locale => ['text' => ['type' => 'doc', 'content' => []]]],
    ]);
    PageBlock::factory()->for($page)->create([
        'type' => 'hero',
        'order' => 0,
        'data' => [$locale => ['text' => ['type' => 'doc', 'content' => []]]],
    ]);
    PageBlock::factory()->for($page)->create([
        'type' => $type,
        'order' => $order,
        'data' => array_map(fn (array $document): array => ['text' => $document], $documents),
    ]);

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', $documents[$locale]));
})->with(['current block' => ['tiptap-text'], 'legacy block' => ['tip-tap-text']])
    ->with(['German' => ['de'], 'English' => ['en']])
    ->with(['explicit order' => [10], 'unset order' => [null]]);

it('reads editor content through archived deleted hidden and expired records', function () {
    app()->setLocale('de');

    $document = ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
    $page = Page::factory()->notPublished()->archived()->create(['deleted_at' => now()]);
    $post = Post::factory()->notPublished()->create(['page_id' => $page->id]);
    PageBlock::factory()->for($page)->expired()->create([
        'type' => 'tip-tap-text',
        'data' => ['de' => ['text' => $document]],
        'hidden_at' => now(),
        'deleted_at' => now(),
    ]);

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', $document));
});

it('starts with an empty editor document when no page exists', function () {
    $post = Post::factory()->notPublished()->create();

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', ['type' => 'doc', 'content' => [['type' => 'paragraph']]]));
});

it('starts with an empty editor document when the current locale has no body array', function (string $type, ?array $data) {
    app()->setLocale('de');
    config(['app.fallback_locale' => 'en']);

    $page = Page::factory()->notPublished()->create();
    $post = Post::factory()->notPublished()->create(['page_id' => $page->id]);
    PageBlock::factory()->for($page)->create([
        'type' => $type,
        'data' => $data,
    ]);

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', ['type' => 'doc', 'content' => [['type' => 'paragraph']]]));
})->with([
    'no body block' => ['hero', ['de' => ['text' => ['type' => 'doc', 'content' => []]]]],
    'missing data' => ['tiptap-text', null],
    'missing text' => ['tiptap-text', ['de' => ['style' => 'intro']]],
    'non-array text' => ['tip-tap-text', ['de' => ['text' => 'Stored legacy string']]],
    'missing current locale' => ['tip-tap-text', ['en' => ['text' => ['type' => 'doc', 'content' => []]]]],
]);

it('preserves a stored body array without applying write normalization on read', function () {
    app()->setLocale('de');

    $document = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Stored body.']]];
    $page = Page::factory()->notPublished()->create();
    $post = Post::factory()->notPublished()->create(['page_id' => $page->id]);
    PageBlock::factory()->for($page)->create([
        'type' => 'tip-tap-text',
        'data' => ['de' => ['text' => $document]],
    ]);

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', $document));
});

it('uses the same empty document for a new editor and an empty saved post', function () {
    app()->setLocale('de');

    $emptyDocument = ['type' => 'doc', 'content' => [['type' => 'paragraph']]];

    get(route('posts.create'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', $emptyDocument));

    post(route('posts.store'), ['title' => 'Empty post', 'slug' => 'empty-post'])
        ->assertRedirect();

    $post = Post::query()->withNotPublished()->sole();
    $body = PageBlock::query()->withNotPublished()->where('page_id', $post->page_id)->sole();

    expect($body->getTranslation('data', 'de', false)['text'])->toBe($emptyDocument);

    get(route('posts.edit', $post))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/edit-post')
            ->where('initialContent', $emptyDocument));
});
