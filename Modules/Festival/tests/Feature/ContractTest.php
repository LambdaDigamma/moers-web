<?php

use Modules\Events\Enums\ScheduleDisplay;
use Modules\Festival\Content\ContentBlockType;
use Modules\Festival\News\NewsItemKind;
use Modules\Management\Models\Organisation;
use Modules\News\Models\NewsSection;
use Modules\News\NewsTab\NewsSectionLayout;
use Symfony\Component\Yaml\Yaml;

/**
 * Enum values in the festival document are copies of PHP values; a value missing from the
 * document would reach the generated clients as an unknown case, which they reject.
 *
 * @return array<string, mixed>
 */
function festivalDocument(): array
{
    return Yaml::parseFile(base_path('openapi-festival.yml'));
}

test('documented enums match the values the API can send', function (array $documented, array $actual) {
    expect($documented)->toEqualCanonicalizing($actual);
})->with([
    'schedule display' => fn () => [
        festivalDocument()['components']['schemas']['Event']['properties']['schedule_display']['enum'],
        array_column(ScheduleDisplay::cases(), 'value'),
    ],
    'section layout' => fn () => [
        festivalDocument()['components']['schemas']['NewsSection']['properties']['layout']['enum'],
        array_column(NewsSectionLayout::cases(), 'value'),
    ],
    'news item kind' => fn () => [
        festivalDocument()['components']['schemas']['NewsItem']['properties']['kind']['enum'],
        array_column(NewsItemKind::cases(), 'value'),
    ],
    'content block types' => fn () => [
        array_keys(festivalDocument()['components']['schemas']['ContentBlock']['discriminator']['mapping']),
        array_column(ContentBlockType::cases(), 'value'),
    ],
    'app config platform' => fn () => [
        collect(festivalDocument()['paths']['/v2/festival/app-config']['get']['parameters'])
            ->firstWhere('name', 'platform')['schema']['enum'],
        array_keys(config('festival.app_update')),
    ],
]);

test('every content block type names its own schema, whose type is that block type', function () {
    $schemas = festivalDocument()['components']['schemas'];

    foreach ($schemas['ContentBlock']['discriminator']['mapping'] as $type => $reference) {
        $schema = $schemas[basename($reference)];

        expect($schema['properties']['type']['enum'])->toBe([$type])
            ->and($schemas['ContentBlock']['oneOf'])->toContain(['$ref' => $reference]);
    }
});

test('the festival news sections use known layouts and feeds of the festival organisation', function () {
    $sections = NewsSection::query()->ownedBy(Organisation::festival())->with('feeds')->get();

    expect($sections)->not->toBeEmpty();

    foreach ($sections as $section) {
        expect($section->layout)->toBeInstanceOf(NewsSectionLayout::class)
            ->and($section->item_limit)->toBeGreaterThan(0)->toBeLessThanOrEqual(NewsSection::MAX_ITEMS)
            ->and($section->feeds)->not->toBeEmpty()
            ->and($section->feeds->pluck('organisation_id')->unique()->all())->toBe([Organisation::festival()->id]);
    }
});
