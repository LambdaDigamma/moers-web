<?php

use App\Models\Media;
use App\Models\PageBlock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('../');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * The organisations besides the festival and city organisations, which the migrations create.
 *
 * @return Builder<Organisation>
 */
function organisationsBesidesContentOwners(): Builder
{
    return Organisation::query()->whereNotIn('slug', [config('cms.festival_organisation'), config('cms.city_organisation')]);
}

function festivalFeed(string $identifier, string $name = 'Feed'): Feed
{
    return Feed::query()->byIdentifier($identifier)->first()
        ?? Feed::factory()->create(['identifier' => $identifier, 'name' => ['en' => $name, 'de' => $name]]);
}

function festivalPost(Feed $feed, array $attributes = [], ?int $order = null): Post
{
    $post = Post::factory()->published()->create($attributes);
    $feed->posts()->attach($post->id, ['order' => $order]);

    return $post;
}

/**
 * Page blocks cannot take media through the media library here, as their collections need
 * Media Library Pro. Rows from the previous system exist, so one is written directly.
 */
function festivalNewsBlockImage(PageBlock $block, string $fileName, int $order, array $caption = []): Media
{
    $media = (new Media)->forceFill([
        'model_type' => $block->getMorphClass(),
        'model_id' => $block->id,
        'uuid' => (string) Str::uuid(),
        'collection_name' => 'images',
        'name' => $fileName,
        'file_name' => $fileName,
        'mime_type' => 'image/jpeg',
        'disk' => 'media',
        'conversions_disk' => 'media',
        'size' => 100,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images' => [],
        'order_column' => $order,
        'caption' => $caption,
    ]);
    $media->save();

    Storage::disk('media')->put($media->getPathRelativeToRoot(), 'image');

    return $media;
}
