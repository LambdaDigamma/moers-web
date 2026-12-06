<?php

use App\Api\Changes\DropPageBlocks;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Content\Assets\AssetRepository;
use Modules\Content\Entries\EntryRepository;
use Modules\Management\Models\Organisation;
use Modules\News\NewsTab\NewsSectionLayout;
use Modules\News\Pages\Blocks\PageBlockType;

use function Pest\Laravel\getJson;

class DropBannersAndVideoSections extends DropPageBlocks
{
    public function description(): string
    {
        return 'Pages may contain banners and sections with the `videos` layout.';
    }

    public function types(): array
    {
        return [PageBlockType::Banner];
    }

    public function layouts(): array
    {
        return [NewsSectionLayout::Videos];
    }
}

test('a page block change drops its block types and the sections with its layouts', function () {
    $payload = ['data' => ['id' => 'page', 'title' => 'Start', 'blocks' => [
        ['type' => 'text', 'id' => 'intro'],
        ['type' => 'banner', 'id' => 'banner'],
        ['type' => 'section', 'id' => 'videos', 'layout' => 'videos'],
        ['type' => 'section', 'id' => 'latest', 'layout' => 'list'],
    ]]];

    $downgraded = (new DropBannersAndVideoSections)->downgrade($payload, Request::create('/'));

    expect(array_column($downgraded['data']['blocks'], 'id'))->toBe(['intro', 'latest'])
        ->and(array_is_list($downgraded['data']['blocks']))->toBeTrue()
        ->and((new DropBannersAndVideoSections)->downgrade(['message' => 'Not Found'], Request::create('/')))->toBe(['message' => 'Not Found']);
});

test('a page block change applies to the pages and the screens only', function () {
    $change = new DropBannersAndVideoSections;

    expect($change->affectsRoute('festival.v2.pages.show'))->toBeTrue()
        ->and($change->affectsRoute('festival.v2.screens.news'))->toBeTrue()
        ->and($change->affectsRoute('festival.v2.news.feed'))->toBeFalse();
});

test('apps pinned to an older version do not receive the blocks a newer version added', function () {
    Storage::fake('media');
    $this->withoutOpenApiValidation();
    config(['api.versions' => ['2026-12-01' => [], '2027-03-01' => [DropBannersAndVideoSections::class]]]);
    $image = app(AssetRepository::class)->upload(Organisation::festival(), 'pages', UploadedFile::fake()->image('banner.jpg'));
    $page = app(EntryRepository::class)->create(Organisation::festival(), 'pages', ['title' => 'Start', 'blocks' => [
        ['id' => 'intro', 'type' => 'text', 'enabled' => true, 'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hallo']]]]],
        ['id' => 'banner', 'type' => 'banner', 'enabled' => true, 'image' => $image->path, 'title' => 'Festival'],
    ]], published: true);
    $url = "https://moers.app/api/v2/festival/pages/{$page->id}";

    expect(getJson($url, ['Moers-Version' => '2026-12-01'])->assertOk()->json('data.blocks.*.id'))->toBe(['intro'])
        ->and(getJson($url, ['Moers-Version' => '2027-03-01'])->assertOk()->json('data.blocks.*.id'))->toBe(['intro', 'banner']);
});
