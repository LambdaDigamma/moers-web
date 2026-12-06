<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeEach(function () {
    $this->editor = User::factory()->create();
    $this->organisation = Organisation::factory()->withMember($this->editor, OrganisationRole::Editor)->create();
});

test('unpublished post can be published now', function () {
    actingAs($this->editor);
    $post = Post::factory()->for($this->organisation)->create();
    expect($post->published_at)->toBeNull();

    postJson(route('organisations.posts.publish', [$this->organisation, $post->id]))->assertSuccessful();
    expect(Post::find($post->id)->published_at)->not->toBeNull();
});

test('unpublished post can be published at specific time', function () {
    actingAs($this->editor);
    $page = Page::factory()->notPublished()->create();
    $block = PageBlock::factory()
        ->for($page)
        ->create([
            'type' => 'tiptap-text',
        ]);
    $post = Post::factory()->for($this->organisation)->create(['page_id' => $page->id]);
    expect($post->published_at)->toBeNull();

    $publishAt = Carbon::now()->addMinutes(60);

    postJson(route('organisations.posts.publish', [$this->organisation, $post->id]), [
        'published_at' => $publishAt->toDateTimeString(),
    ])->assertSuccessful();

    expect(Post::query()->withNotPublished()->find($post->id)->published_at->toDateTimeString())
        ->toBe($publishAt->toDateTimeString());

    expect($page->refresh()->published_at?->toDateTimeString())
        ->toBe($publishAt->toDateTimeString())
        ->and($block->refresh()->published_at?->toDateTimeString())
        ->toBe($publishAt->toDateTimeString());
});

test('published post can be unpublished', function () {
    actingAs($this->editor);
    $page = Page::factory()->published()->create();
    $block = PageBlock::factory()
        ->published()
        ->for($page)
        ->create([
            'type' => 'tiptap-text',
        ]);
    $post = Post::factory()->for($this->organisation)->published()->create(['page_id' => $page->id]);
    expect($post->published_at)->not->toBeNull();

    postJson(route('organisations.posts.unpublish', [$this->organisation, $post->id]))->assertSuccessful();
    expect(Post::query()->withNotPublished()->find($post->id)->published_at)
        ->toBeNull()
        ->and($page->refresh()->published_at)
        ->toBeNull()
        ->and($block->refresh()->published_at)
        ->toBeNull();
});
