<?php

use Modules\Events\Enums\ScheduleDisplay;
use Modules\Festival\News\NewsSectionLayout;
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
    'app config platform' => fn () => [
        collect(festivalDocument()['paths']['/v2/festival/app-config']['get']['parameters'])
            ->firstWhere('name', 'platform')['schema']['enum'],
        array_keys(config('festival.app_update')),
    ],
]);

test('the configured news sections use known feeds and layouts', function () {
    foreach (config('festival.news.sections') as $section) {
        expect($section['feed'])->toBeInstanceOf(App\Festival\FestivalFeed::class)
            ->and($section['layout'])->toBeInstanceOf(NewsSectionLayout::class)
            ->and($section['limit'])->toBeInt()->toBeGreaterThan(0);
    }
});
