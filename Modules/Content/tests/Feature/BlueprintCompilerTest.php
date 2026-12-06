<?php

use Modules\Content\Blueprints\BlueprintCompiler;
use Modules\Content\Blueprints\BlueprintRegistry;
use Modules\Content\Collections\Collections;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Globals\GlobalSets;
use Modules\Content\Sites\Sites;
use Modules\Content\Tests\Support\ContentFixtures;

it('compiles every shipped blueprint, fieldset, collection and global set', function () {
    $registry = app(BlueprintRegistry::class);

    expect($registry->keys())->toContain('collections.pages.page', 'globals.app_screens');

    foreach ($registry->keys() as $key) {
        expect($registry->get($key)->fields)->not->toBeEmpty();
    }

    foreach (glob(resource_path('fieldsets').'/{,*/}*.yaml', GLOB_BRACE) as $file) {
        $handle = str_replace('/', '.', substr($file, strlen(resource_path('fieldsets')) + 1, -5));
        expect(app(BlueprintCompiler::class)->compileFieldset($handle))->not->toBeEmpty();
    }

    foreach (app(Collections::class)->handles() as $collection) {
        $definition = app(Collections::class)->get($collection);
        expect($registry->get($definition->blueprintKey()))->not->toBeNull();
    }

    foreach (app(GlobalSets::class)->handles() as $handle) {
        expect($registry->get(app(GlobalSets::class)->get($handle)->blueprintKey()))->not->toBeNull();
    }

    expect(app(Sites::class)->default()->handle)->toBe('de');
});

it('compiles the pages blueprint and collection as the apps expect them', function () {
    $blueprint = app(BlueprintRegistry::class)->get('collections.pages.page');
    $sets = $blueprint->field('blocks')['config']['sets'];

    expect($blueprint->localizableFields())->toEqualCanonicalizing(['title', 'blocks', 'slug'])
        ->and($blueprint->field('title')['required'])->toBeTrue()
        ->and($sets['text']['group'])->toBe('content')
        ->and(array_keys($sets['text']['fields']))->toBe(['heading', 'body'])
        ->and(app(Collections::class)->get('pages'))
        ->sites->toBe(['de', 'en'])
        ->propagate->toBeTrue()
        ->revisions->toBeTrue();

    $news = app(BlueprintRegistry::class)->get('globals.app_screens')->field('news');

    expect($news['type'])->toBe('entries')
        ->and($news['config'])->toBe(['collections' => ['pages'], 'max_items' => 1]);
});

it('lays out tabs, sections and fields', function () {
    $blueprint = ContentFixtures::compile([
        'title' => 'Event',
        'tabs' => [
            'main' => ['display' => 'Main', 'sections' => [
                ['display' => 'Basics', 'fields' => [['handle' => 'title', 'field' => ['type' => 'text', 'required' => true]]]],
                ['fields' => [['handle' => 'count', 'field' => ['type' => 'integer', 'min' => 1, 'max' => 5, 'default' => 2]]]],
            ]],
            'sidebar' => ['sections' => [['fields' => [['handle' => 'featured', 'field' => ['type' => 'toggle', 'width' => 50]]]]]],
        ],
    ]);

    expect($blueprint->title)->toBe('Event')
        ->and($blueprint->tabs)->toHaveCount(2)
        ->and($blueprint->tabs[0]['sections'][0])->toBe(['display' => 'Basics', 'fields' => ['title']])
        ->and($blueprint->tabs[1]['display'])->toBe('Sidebar')
        ->and(array_keys($blueprint->fields))->toBe(['title', 'count', 'featured'])
        ->and($blueprint->field('count'))->toMatchArray(['default' => 2, 'config' => ['min' => 1, 'max' => 5], 'display' => 'Count'])
        ->and($blueprint->field('featured')['width'])->toBe(50);
});

it('imports fieldsets with a prefix and references single fields with config overrides', function () {
    $blueprint = ContentFixtures::fields([
        ['import' => 'link_fields', 'prefix' => 'cta_'],
        ['handle' => 'headline', 'field' => 'common.heading', 'config' => ['display' => 'Headline', 'required' => true]],
        ['import' => 'nested.deep'],
    ], [
        'link_fields' => ['title' => 'Link', 'fields' => [
            ['handle' => 'label', 'field' => ['type' => 'text']],
            ['handle' => 'url', 'field' => ['type' => 'link', 'if' => ['label' => 'not empty']]],
        ]],
        'common' => ['fields' => [['handle' => 'heading', 'field' => ['type' => 'text', 'character_limit' => 80]]]],
        'nested.deep' => ['fields' => [['import' => 'common']]],
    ]);

    expect(array_keys($blueprint->fields))->toBe(['cta_label', 'cta_url', 'headline', 'heading'])
        ->and($blueprint->field('cta_url')['if'])->toBe(['cta_label' => 'not empty'])
        ->and($blueprint->field('headline'))->toMatchArray(['display' => 'Headline', 'required' => true, 'config' => ['character_limit' => 80]]);
});

it('wraps flat replicator sets into the group main and keeps grouped sets', function () {
    $flat = ContentFixtures::fields([['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => [
        'note' => ['fields' => [['handle' => 'text', 'field' => ['type' => 'text']]]],
    ]]]]);
    $grouped = ContentFixtures::fields([['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => [
        'media' => ['display' => 'Media', 'icon' => 'image', 'sets' => [
            'quote' => ['display' => 'Quote', 'icon' => 'quote', 'fields' => [['handle' => 'text', 'field' => ['type' => 'textarea']]]],
        ]],
    ]]]]);

    expect($flat->field('blocks')['config']['groups'])->toBe(['main' => ['handle' => 'main', 'display' => 'Main']])
        ->and($flat->field('blocks')['config']['sets']['note']['group'])->toBe('main')
        ->and($grouped->field('blocks')['config']['groups']['media'])->toBe(['handle' => 'media', 'display' => 'Media', 'icon' => 'image'])
        ->and($grouped->field('blocks')['config']['sets']['quote'])->toMatchArray(['group' => 'media', 'icon' => 'quote', 'display' => 'Quote']);
});

it('rejects what it does not support', function (array $field, string $message) {
    expect(fn () => ContentFixtures::fields([$field]))->toThrow(InvalidContentDefinition::class, $message);
})->with([
    'an unknown fieldtype' => [['handle' => 'a', 'field' => ['type' => 'markdown']], 'Unknown fieldtype "markdown"'],
    'an unknown field key' => [['handle' => 'a', 'field' => ['type' => 'text', 'antlers' => true]], 'Unknown key(s) antlers'],
    'a key of another fieldtype' => [['handle' => 'a', 'field' => ['type' => 'toggle', 'options' => ['a' => 'A']]], 'Unknown key(s) options'],
    'an unknown validation rule' => [['handle' => 'a', 'field' => ['type' => 'text', 'validate' => ['unique:users']]], "rule 'unique' is not supported"],
    'a rule with bad parameters' => [['handle' => 'a', 'field' => ['type' => 'text', 'validate' => 'max:many']], "'max:many' has the wrong parameters"],
    'a non-boolean localizable' => [['handle' => 'a', 'field' => ['type' => 'text', 'localizable' => 'yes']], 'Expected true or false'],
    'an invalid handle' => [['handle' => 'Title', 'field' => ['type' => 'text']], 'Expected a lowercase handle'],
    'a default of the wrong type' => [['handle' => 'a', 'field' => ['type' => 'integer', 'max' => 3, 'default' => 5]], 'The default is not a valid integer value'],
    'a select without options' => [['handle' => 'a', 'field' => ['type' => 'select']], 'Expected at least one option'],
    'entries without collections' => [['handle' => 'a', 'field' => ['type' => 'entries']], 'Expected a non-empty list of handles'],
    'a replicator without sets' => [['handle' => 'a', 'field' => ['type' => 'replicator']], 'Expected a mapping'],
    'a set with an unknown key' => [['handle' => 'a', 'field' => ['type' => 'replicator', 'sets' => ['b' => ['fields' => [], 'preview' => 'x']]]], 'Unknown key(s) preview'],
    'a set field called id' => [['handle' => 'a', 'field' => ['type' => 'replicator', 'sets' => ['b' => ['fields' => [['handle' => 'id', 'field' => ['type' => 'text']]]]]]], "cannot be called 'id'"],
    'mixed grouped and flat sets' => [['handle' => 'a', 'field' => ['type' => 'replicator', 'sets' => ['g' => ['sets' => ['b' => ['fields' => []]]], 'c' => ['fields' => []]]]], 'Either group every set or none'],
    'a contains condition' => [['handle' => 'a', 'field' => ['type' => 'text', 'if' => ['a' => 'contains x']]], 'Expected a plain value'],
    'a greater-than condition' => [['handle' => 'a', 'field' => ['type' => 'text', 'unless' => ['a' => '> 3']]], 'Expected a plain value'],
    'a negated condition' => [['handle' => 'a', 'field' => ['type' => 'text', 'if' => ['a' => 'not x']]], 'Expected a plain value'],
    'a null condition' => [['handle' => 'a', 'field' => ['type' => 'text', 'if' => ['a' => null]]], 'Expected a plain value'],
    'a list condition' => [['handle' => 'a', 'field' => ['type' => 'text', 'if' => ['a' => ['x', 'y']]]], 'Expected a plain value'],
    'if_any' => [['handle' => 'a', 'field' => ['type' => 'text', 'if_any' => ['a' => 'x']]], 'Unknown key(s) if_any'],
    'unless_any' => [['handle' => 'a', 'field' => ['type' => 'text', 'unless_any' => ['a' => 'x']]], 'Unknown key(s) unless_any'],
    'hide_when' => [['handle' => 'a', 'field' => ['type' => 'text', 'hide_when' => ['a' => 'x']]], 'Unknown key(s) hide_when'],
    'a condition on a missing field' => [['handle' => 'a', 'field' => ['type' => 'text', 'if' => ['b' => 'x']]], "condition on 'b'"],
    'a condition into another level' => [['handle' => 'a', 'field' => ['type' => 'text', 'if' => ['root.b' => 'x']]], 'Conditions can only refer to fields next to this one'],
    'show_when' => [['handle' => 'a', 'field' => ['type' => 'text', 'show_when' => ['a' => 'x']]], 'Unknown key(s) show_when'],
    'config on an inline field' => [['handle' => 'a', 'field' => ['type' => 'text'], 'config' => ['display' => 'A']], 'config only overrides'],
]);

it('rejects unknown keys at the blueprint, tab and section level', function (array $blueprint, string $message) {
    expect(fn () => ContentFixtures::compile($blueprint))->toThrow(InvalidContentDefinition::class, $message);
})->with([
    'blueprint' => [['title' => 'X', 'hide' => true, 'tabs' => []], 'Unknown key(s) hide'],
    'tab' => [['tabs' => ['main' => ['sections' => [], 'sidebar' => true]]], 'Unknown key(s) sidebar'],
    'section' => [['tabs' => ['main' => ['sections' => [['fields' => [], 'collapsible' => true]]]]], 'Unknown key(s) collapsible'],
    'no tabs' => [['title' => 'X', 'fields' => []], 'Unknown key(s) fields'],
]);

it('rejects duplicate handles across sections', function () {
    expect(fn () => ContentFixtures::compile(['tabs' => [
        'a' => ['sections' => [['fields' => [['handle' => 'title', 'field' => ['type' => 'text']]]]]],
        'b' => ['sections' => [['fields' => [['handle' => 'title', 'field' => ['type' => 'textarea']]]]]],
    ]]))->toThrow(InvalidContentDefinition::class, "'title' is used twice");
});

it('rejects import cycles, deep imports and missing fieldsets', function () {
    expect(fn () => ContentFixtures::fields([['import' => 'a']], [
        'a' => ['fields' => [['import' => 'b']]],
        'b' => ['fields' => [['import' => 'a']]],
    ]))->toThrow(InvalidContentDefinition::class, 'cycle: a → b → a');

    $chain = [];

    foreach (range(1, 6) as $level) {
        $chain['level'.$level] = ['fields' => [$level === 6 ? ['handle' => 'x', 'field' => ['type' => 'text']] : ['import' => 'level'.($level + 1)]]];
    }

    expect(fn () => ContentFixtures::fields([['import' => 'level1']], $chain))
        ->toThrow(InvalidContentDefinition::class, 'nested deeper than 5 levels');

    expect(fn () => ContentFixtures::fields([['import' => 'missing']]))
        ->toThrow(InvalidContentDefinition::class, 'The file does not exist');

    expect(fn () => ContentFixtures::fields([['handle' => 'a', 'field' => 'common.nope']], ['common' => ['fields' => []]]))
        ->toThrow(InvalidContentDefinition::class, "has no field 'nope'");
});

it('rejects YAML with objects or invalid syntax', function () {
    $path = sys_get_temp_dir().'/content-invalid-'.uniqid().'.yaml';
    file_put_contents($path, "title: [unclosed\n");

    expect(fn () => app(BlueprintCompiler::class)->compile($path, 'x'))->toThrow(InvalidContentDefinition::class);
});

it('finds blueprints by namespace and refuses malformed keys', function () {
    $registry = app(BlueprintRegistry::class);

    expect($registry->file('assets.pages'))->toEndWith('blueprints/assets/pages.yaml')
        ->and($registry->exists('assets.pages'))->toBeTrue()
        ->and($registry->exists('assets.missing'))->toBeFalse()
        ->and($registry->exists('collections.pages.page'))->toBeTrue()
        ->and($registry->get('collections.pages.page'))->toBe($registry->get('collections.pages.page'))
        ->and(fn () => $registry->file('collections.pages'))->toThrow(InvalidContentDefinition::class)
        ->and(fn () => $registry->file('globals.../secrets'))->toThrow(InvalidContentDefinition::class);
});
