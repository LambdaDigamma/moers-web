<?php

use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Sites\Sites;

it('reads the sites with German as the default', function () {
    $sites = app(Sites::class);

    expect(array_keys($sites->all()))->toBe(['de', 'en'])
        ->and($sites->default()->handle)->toBe('de')
        ->and($sites->get('en'))->name->toBe('English')->lang->toBe('en')->locale->toBe('en_US')
        ->and(fn () => $sites->get('fr'))->toThrow(InvalidContentDefinition::class);
});

it('picks the site for an Accept-Language header', function (?string $header, string $site) {
    expect(app(Sites::class)->fromLanguage($header)->handle)->toBe($site);
})->with([
    'none' => [null, 'de'],
    'empty' => ['', 'de'],
    'English' => ['en', 'en'],
    'a regional English' => ['en-GB', 'en'],
    'German first' => ['de-DE,de;q=0.9,en;q=0.8', 'de'],
    'English preferred by weight' => ['de;q=0.5,en;q=0.9', 'en'],
    'an unknown language' => ['fr-FR,fr;q=0.9', 'de'],
    'an unknown language, then English' => ['fr,en;q=0.5', 'en'],
    'a wildcard' => ['*', 'de'],
    'garbage' => ['<script>', 'de'],
]);
