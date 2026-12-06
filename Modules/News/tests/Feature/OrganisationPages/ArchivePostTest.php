<?php

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\User;
use Modules\Management\Enums\OrganisationRole;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Post;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    $this->editor = User::factory()->create();
    $this->organisation = Organisation::factory()->withMember($this->editor, OrganisationRole::Editor)->create();
});

test('post can be archived', function () {
    actingAs($this->editor);
    $page = Page::factory()->published()->create();
    PageBlock::factory()
        ->published()
        ->for($page)
        ->create([
            'type' => 'tiptap-text',
        ]);
    $post = Post::factory()->for($this->organisation)->published()->create(['page_id' => $page->id]);
    expect($post->archived_at)->toBeNull();

    postJson(route('organisations.posts.archive', [$this->organisation, $post->id]))->assertSuccessful();
    expect(Post::query()->withNotPublished()->withArchived()->find($post->id)->archived_at)
        ->not->toBeNull()
        ->and($page->refresh()->archived_at)
        ->not->toBeNull();

    getJson(route('festival.v1.pages.show', $page))->assertNotFound();
});

test('not published post can be archived', function () {
    actingAs($this->editor);
    $post = Post::factory()->for($this->organisation)->create();
    expect($post->archived_at)->toBeNull();

    postJson(route('organisations.posts.archive', [$this->organisation, $post->id]))->assertSuccessful();
    expect(Post::query()->withNotPublished()->withArchived()->find($post->id)->archived_at)
        ->not->toBeNull();
});

test('archived post can be unarchived', function () {
    actingAs($this->editor);
    $page = Page::factory()->published()->archived()->create();
    PageBlock::factory()
        ->published()
        ->for($page)
        ->create([
            'type' => 'tiptap-text',
        ]);
    $post = Post::factory()->for($this->organisation)->published()->archived()->create(['page_id' => $page->id]);
    expect($post->archived_at)->not->toBeNull();

    postJson(route('organisations.posts.unarchive', [$this->organisation, $post->id]))->assertSuccessful();
    expect(Post::query()->withNotPublished()->withArchived()->find($post->id)->archived_at)
        ->toBeNull()
        ->and($page->refresh()->archived_at)
        ->toBeNull();

    getJson(route('festival.v1.pages.show', $page))->assertSuccessful();
});

test('archived not published post can be unarchived', function () {
    actingAs($this->editor);
    $post = Post::factory()->for($this->organisation)->archived()->create();

    expect($post->archived_at)->not->toBeNull();

    postJson(route('organisations.posts.unarchive', [$this->organisation, $post->id]))->assertSuccessful();
    expect(Post::query()->withNotPublished()->withArchived()->find($post->id)->archived_at)->toBeNull();
});
