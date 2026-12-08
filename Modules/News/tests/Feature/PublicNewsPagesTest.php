<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('shows published news on the public index', function () {
    $post = Post::factory()->published()->create([
        'title' => 'Stadtfest startet',
        'summary' => 'Am Wochenende beginnt das Stadtfest.',
        'external_href' => 'https://example.com/stadtfest',
    ]);
    $feed = Feed::factory()->create([
        'name' => 'Rheinische Post',
    ]);
    $feed->posts()->attach($post, ['order' => 0]);

    Post::factory()->notPublished()->create([
        'title' => 'Nur intern',
    ]);

    get('/news')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/index')
            ->has('posts.data', 1)
            ->where('posts.data.0.title', 'Stadtfest startet')
            ->where('posts.data.0.external_href', 'https://example.com/stadtfest')
            ->where('posts.data.0.header_image_url', null)
            ->where('posts.data.0.source_name', 'Rheinische Post'));
});

it('shows a public news detail page for published posts', function () {
    $post = Post::factory()->published()->create([
        'title' => 'Neuer Wochenmarkt',
        'summary' => 'Der Wochenmarkt findet ab sofort mittwochs statt.',
    ]);

    get("/news/{$post->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/show')
            ->where('post.title', 'Neuer Wochenmarkt')
            ->where('post.summary', 'Der Wochenmarkt findet ab sofort mittwochs statt.'));
});

it('shows a post\'s header picture, source and body on its detail page', function () {
    Storage::fake('media');
    $page = Page::factory()->published()->create();
    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tiptap-text',
        'data' => ['de' => ['text' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Der Markt zieht auf den Neumarkt.']]],
            ['type' => 'blockquote', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Wir freuen uns!']]]]],
        ]]]],
    ]);
    $post = Post::factory()->published()->create(['title' => 'Neuer Wochenmarkt', 'summary' => 'Kurz gesagt.', 'page_id' => $page->id]);
    $post->addMedia(UploadedFile::fake()->image('markt.jpg'))->toMediaCollection(Post::HEADER_COLLECTION);
    Feed::factory()->create(['name' => 'Aus der Stadt'])->posts()->attach($post, ['order' => 0]);

    get("/news/{$post->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.lead', 'Kurz gesagt.')
            ->where('post.source_name', 'Aus der Stadt')
            ->where('post.header_image.url', fn (string $url) => str_contains($url, 'markt'))
            ->where('post.blocks.0.type', 'text')
            ->where('post.blocks.0.text.content.0.content.0.text', 'Der Markt zieht auf den Neumarkt.')
            ->where('post.blocks.1', ['type' => 'quote', 'text' => 'Wir freuen uns!', 'source' => null]));
});

it('leaves out the lead when the body starts with the summary', function () {
    $page = Page::factory()->published()->create();
    PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tiptap-text',
        'data' => ['de' => ['text' => ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Kurz gesagt.']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Und ausführlich.']]],
        ]]]],
    ]);
    $post = Post::factory()->published()->create(['summary' => 'Kurz gesagt.', 'page_id' => $page->id]);

    get("/news/{$post->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.lead', null)
            ->has('post.blocks.0.text.content', 2));
});

it('shows the summary as the body of a post without content', function () {
    $post = Post::factory()->published()->create(['summary' => 'Nur eine Zusammenfassung.']);

    get("/news/{$post->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.lead', null)
            ->where('post.header_image', null)
            ->where('post.blocks.0.text.content.0.content.0.text', 'Nur eine Zusammenfassung.'));
});

it('does not expose unpublished news publicly', function () {
    $post = Post::factory()->notPublished()->create();

    get("/news/{$post->id}")
        ->assertNotFound();
});

it('keeps drafts off the public listing even for admins, who get a link to edit each post', function () {
    $post = Post::factory()->published()->create([
        'title' => 'Oeffentlich',
    ]);
    Post::factory()->notPublished()->create([
        'title' => 'Entwurf',
    ]);

    actingAs(UserFactory::new()->admin()->create());

    get('/news')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/index')
            ->has('posts.data', 1)
            ->where('posts.data.0.title', 'Oeffentlich')
            ->where('posts.data.0.edit_url', route('organisations.posts.edit', [$post->organisation->slug, $post->id])));
});

it('offers no edit link to visitors who may not edit the post', function () {
    Post::factory()->published()->create();

    get('/news')->assertInertia(fn (Assert $page) => $page->where('posts.data.0.edit_url', null));

    actingAs(UserFactory::new()->create());

    get('/news')->assertInertia(fn (Assert $page) => $page->where('posts.data.0.edit_url', null));
});

it('lets those who may edit a draft preview it on its public page', function () {
    $post = Post::factory()->notPublished()->create([
        'title' => 'Interner Entwurf',
    ]);

    actingAs(UserFactory::new()->admin()->create());

    get("/news/{$post->id}")
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/show')
            ->where('post.title', 'Interner Entwurf')
            ->where('post.edit_url', route('organisations.posts.edit', [$post->organisation->slug, $post->id])));
});

it('lets only those who may edit a draft preview it', function (string $who, bool $mayPreview) {
    $organisation = Organisation::factory()->create();
    $author = User::factory()->create();
    $organisation->users()->attach($author, ['role' => OrganisationRole::Author->value]);
    $draft = Post::factory()->for($organisation)->notPublished()->create(['created_by' => $author->id]);

    $viewer = match ($who) {
        'its author' => $author,
        'another author' => tap(User::factory()->create(), fn (User $user) => $organisation->users()->attach($user, ['role' => OrganisationRole::Author->value])),
        'a viewer' => tap(User::factory()->create(), fn (User $user) => $organisation->users()->attach($user, ['role' => OrganisationRole::Viewer->value])),
        'an editor' => tap(User::factory()->create(), fn (User $user) => $organisation->users()->attach($user, ['role' => OrganisationRole::Editor->value])),
        'an unverified editor' => tap(User::factory()->unverified()->create(), fn (User $user) => $organisation->users()->attach($user, ['role' => OrganisationRole::Editor->value])),
        'an editor elsewhere' => tap(User::factory()->create(), fn (User $user) => Organisation::factory()->create()->users()->attach($user, ['role' => OrganisationRole::Editor->value])),
    };

    actingAs($viewer);

    $response = get("/news/{$draft->id}");

    $mayPreview
        ? $response->assertSuccessful()->assertInertia(fn (Assert $page) => $page->where('post.edit_url', route('organisations.posts.edit', [$organisation->slug, $draft->id])))
        : $response->assertNotFound();
})->with([
    'its author' => ['its author', true],
    'an editor' => ['an editor', true],
    'another author' => ['another author', false],
    'a viewer' => ['a viewer', false],
    'an unverified editor' => ['an unverified editor', false],
    'an editor elsewhere' => ['an editor elsewhere', false],
]);

it('checks a member\'s rights on the news list without a query per post', function () {
    $organisation = Organisation::factory()->create();
    $editor = User::factory()->create();
    $organisation->users()->attach($editor, ['role' => OrganisationRole::Editor->value]);
    Post::factory()->for($organisation)->published()->count(2)->create();

    actingAs($editor);

    /** Counted after a first request, which fills Bouncer's role cache. */
    $queriesFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        get('/news')->assertSuccessful();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    get('/news')->assertSuccessful();
    $withTwoPosts = $queriesFor();
    Post::factory()->for($organisation)->published()->count(6)->create();

    expect($queriesFor())->toBe($withTwoPosts);
    get('/news')->assertInertia(fn (Assert $page) => $page->where('posts.data.0.edit_url', fn (?string $url) => $url !== null));
});
