<?php

use App\Models\Media;
use App\Models\Page;
use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Events\Models\Event;
use Modules\Events\Models\Ticket;
use Modules\Events\Models\TicketOption;
use Modules\Locations\Models\Location;
use Modules\Multimedia\Models\RadioBroadcast;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

it('serializes every translated public field in the requested locale with fallback', function (string $modelClass, array $fields, string $locale): void {
    config(['app.fallback_locale' => 'de']);
    app()->setLocale('de');

    $model = $modelClass === Media::class ? new Media : $modelClass::factory()->make();
    $expected = [];

    foreach ($fields as $field) {
        $translations = [];
        foreach (['de' => 'Deutsch', 'en' => 'English'] as $language => $text) {
            $translations[$language] = match ($field) {
                'data' => ['text' => $text],
                'extras' => ['source' => $text],
                'tags' => [$text],
                default => $text.' '.$field,
            };
        }
        $model->setTranslations($field, $translations);
        $expected[$field] = $translations[$locale === 'fr' ? 'de' : $locale];
    }

    app()->setLocale($locale);

    expect($model->toArray())->toMatchArray($expected);
})->with([
    'event' => [Event::class, ['name', 'description', 'category']],
    'location' => [Location::class, ['name', 'tags']],
    'ticket' => [Ticket::class, ['name', 'description']],
    'ticket option' => [TicketOption::class, ['name']],
    'feed' => [Feed::class, ['name', 'extras']],
    'post' => [Post::class, ['title', 'summary', 'slug', 'external_href']],
    'radio' => [RadioBroadcast::class, ['title', 'description']],
    'page' => [Page::class, ['title', 'slug', 'summary', 'keywords']],
    'page block' => [PageBlock::class, ['data']],
    'media' => [Media::class, ['alt', 'credits', 'caption']],
])->with(['German' => 'de', 'English' => 'en', 'fallback' => 'fr']);

it('serializes loaded ticket options in the same locale as the ticket', function (string $locale, string $ticketName, string $optionName): void {
    config(['app.fallback_locale' => 'de']);
    app()->setLocale($locale);

    $ticket = Ticket::factory()->published()->create([
        'name' => ['de' => 'Eintritt', 'en' => 'Admission'],
        'description' => ['de' => 'Ein Tag', 'en' => 'One day'],
    ]);
    $option = TicketOption::factory()->for($ticket)->create([
        'name' => ['de' => 'Ermäßigt', 'en' => 'Reduced'],
        'price' => 12,
    ]);

    $payload = $ticket->load('ticketOptions')->toArray();

    expect($payload['name'])->toBe($ticketName)
        ->and($payload['ticket_options'][0]['id'])->toBe($option->id)
        ->and($payload['ticket_options'][0]['name'])->toBe($optionName)
        ->and((float) $payload['ticket_options'][0]['price'])->toBe(12.0);
})->with([
    'German' => ['de', 'Eintritt', 'Ermäßigt'],
    'English' => ['en', 'Admission', 'Reduced'],
    'fallback' => ['fr', 'Eintritt', 'Ermäßigt'],
]);

it('keeps page media and nested block slots with translated content', function (string $locale, string $text): void {
    config(['app.fallback_locale' => 'de', 'media-library.disk_name' => 'media']);
    Storage::fake('media');
    app()->setLocale($locale);

    $page = Page::factory()->published()->create([
        'title' => ['de' => 'Seite', 'en' => 'Page'],
        'slug' => ['de' => 'seite', 'en' => 'page'],
    ]);
    $block = PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'type' => 'tiptap-text',
        'data' => ['de' => ['text' => 'Inhalt'], 'en' => ['text' => 'Content']],
    ]);
    $child = PageBlock::factory()->published()->create([
        'page_id' => $page->id,
        'parent_id' => $block->id,
        'slot' => 'aside',
        'type' => 'tiptap-text',
        'data' => ['de' => ['text' => 'Inhalt'], 'en' => ['text' => 'Content']],
    ]);

    $pageMedia = $page->addMedia(UploadedFile::fake()->image('page.jpg'))->toMediaCollection('header');
    $blockMedia = Media::forceCreate([
        'model_type' => $block->getMorphClass(),
        'model_id' => $block->id,
        'collection_name' => 'media',
        'name' => 'Block attachment',
        'file_name' => 'block.txt',
        'mime_type' => 'text/plain',
        'disk' => 'media',
        'conversions_disk' => 'media',
        'size' => 16,
        'manipulations' => [],
        'custom_properties' => [],
        'generated_conversions' => [],
        'responsive_images' => [],
        'order_column' => 1,
    ]);
    Storage::disk('media')->put($blockMedia->getPathRelativeToRoot(), 'Block attachment');
    foreach ([$pageMedia, $blockMedia] as $media) {
        $media->setTranslation('alt', 'de', 'Bild');
        $media->setTranslation('alt', 'en', 'Image');
        $media->save();
    }

    $payload = $page->load(['media', 'blocks.media', 'blocks.children.media'])->toArray();
    $serializedBlock = collect($payload['blocks'])->firstWhere('id', $block->id);

    expect($payload['title'])->toBe($locale === 'en' ? 'Page' : 'Seite')
        ->and($payload['media_collections']['header'][0]['id'])->toBe($pageMedia->id)
        ->and($payload['media_collections']['header'][0]['alt'])->toBe($locale === 'en' ? 'Image' : 'Bild')
        ->and($serializedBlock['data'])->toBe(['text' => $text])
        ->and($serializedBlock['media_collections']['media'][0]['id'])->toBe($blockMedia->id)
        ->and($serializedBlock['media_collections']['media'][0]['alt'])->toBe($locale === 'en' ? 'Image' : 'Bild')
        ->and($serializedBlock['slots']['aside'][0]['id'])->toBe($child->id)
        ->and($serializedBlock['slots']['aside'][0]['data'])->toBe(['text' => $text]);
})->with([
    'German' => ['de', 'Inhalt'],
    'English' => ['en', 'Content'],
    'fallback' => ['fr', 'Inhalt'],
]);
