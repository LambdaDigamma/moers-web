<?php

use Illuminate\Validation\ValidationException;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\ResourceCatalogs;
use Modules\Content\Tests\Support\ContentFixtures;
use Modules\Content\Tests\Support\FakeCatalog;
use Modules\Management\Models\Organisation;

/**
 * Runs the values through the pipeline and returns the stored values, or the errors by path.
 *
 * @param  list<array<string, mixed>>  $fields
 * @param  array<string, mixed>  $values
 * @return array{stored: array<string, mixed>|null, errors: array<string, list<string>>}
 */
function processContentFields(array $fields, array $values, ?Organisation $organisation = null): array
{
    $blueprint = ContentFixtures::fields($fields);

    try {
        return ['stored' => app(FieldPipeline::class)->process($values, $blueprint->fields, ContentFixtures::context($organisation ?? Organisation::factory()->create())), 'errors' => []];
    } catch (ValidationException $exception) {
        return ['stored' => null, 'errors' => $exception->errors()];
    }
}

/**
 * @param  array<string, mixed>  $marks
 * @return list<array<string, mixed>>
 */
function bardParagraph(string $text, array $marks = []): array
{
    return [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text, ...($marks === [] ? [] : ['marks' => $marks])]]]];
}

it('stores valid values of every scalar fieldtype', function () {
    $result = processContentFields([
        ['handle' => 'title', 'field' => ['type' => 'text', 'character_limit' => 20]],
        ['handle' => 'body', 'field' => ['type' => 'textarea']],
        ['handle' => 'slug', 'field' => ['type' => 'slug']],
        ['handle' => 'featured', 'field' => ['type' => 'toggle']],
        ['handle' => 'limit', 'field' => ['type' => 'integer', 'min' => 1, 'max' => 50]],
        ['handle' => 'layout', 'field' => ['type' => 'select', 'options' => ['list' => 'List', 'grid' => 'Grid']]],
        ['handle' => 'email', 'field' => ['type' => 'text', 'validate' => 'email']],
    ], [
        'title' => 'Hello',
        'body' => "Two\nlines",
        'slug' => 'hello-world-2',
        'featured' => false,
        'limit' => '12',
        'layout' => 'grid',
        'email' => 'team@example.org',
    ]);

    expect($result['errors'])->toBe([])
        ->and($result['stored'])->toBe([
            'title' => 'Hello',
            'body' => "Two\nlines",
            'slug' => 'hello-world-2',
            'featured' => false,
            'limit' => 12,
            'layout' => 'grid',
            'email' => 'team@example.org',
        ]);
});

it('rejects invalid scalar values with errors keyed by field', function (array $field, mixed $value) {
    $result = processContentFields([['handle' => 'value', 'field' => $field]], ['value' => $value]);

    expect($result['stored'])->toBeNull()
        ->and($result['errors'])->toHaveKey('value');
})->with([
    'text that is not text' => [['type' => 'text'], ['a']],
    'text over the character limit' => [['type' => 'text', 'character_limit' => 3], 'four'],
    'text over a line' => [['type' => 'text'], "a\nb"],
    'text failing a max rule' => [['type' => 'text', 'validate' => ['max:3']], 'four'],
    'text failing an email rule' => [['type' => 'text', 'validate' => 'email'], 'nope'],
    'text failing the url rule' => [['type' => 'text', 'validate' => 'url'], 'javascript:alert(1)'],
    'a slug with spaces' => [['type' => 'slug'], 'Hello World'],
    'a toggle as text' => [['type' => 'toggle'], 'true'],
    'an integer below min' => [['type' => 'integer', 'min' => 1], 0],
    'an integer above max' => [['type' => 'integer', 'max' => 50], 51],
    'a float as integer' => [['type' => 'integer'], 1.5],
    'an integer failing a max rule' => [['type' => 'integer', 'validate' => 'max:3'], 12],
    'a select value not offered' => [['type' => 'select', 'options' => ['list' => 'List']], 'grid'],
]);

it('explains failed blueprint rules in German', function (array $field, mixed $value, string $message) {
    expect(processContentFields([['handle' => 'value', 'field' => $field]], ['value' => $value])['errors'])
        ->toBe(['value' => [$message]]);
})->with([
    'text max' => [['type' => 'text', 'validate' => ['max:3']], 'vier', 'Verwende höchstens 3 Zeichen.'],
    'text between' => [['type' => 'text', 'validate' => ['between:2,3']], 'x', 'Verwende 2 bis 3 Zeichen.'],
    'integer min' => [['type' => 'integer', 'validate' => ['min:3']], 1, 'Gib eine Zahl ab 3 ein.'],
    'email' => [['type' => 'text', 'validate' => 'email'], 'nope', 'Gib eine gültige E-Mail-Adresse ein.'],
    'in' => [['type' => 'text', 'validate' => ['in:a,b']], 'c', 'Wähle einen der erlaubten Werte.'],
    'lowercase' => [['type' => 'text', 'validate' => 'lowercase'], 'ABC', 'Verwende nur Kleinbuchstaben.'],
]);

it('refuses undeclared keys and requires required fields', function () {
    $result = processContentFields([
        ['handle' => 'title', 'field' => ['type' => 'text', 'required' => true]],
    ], ['subtitle' => 'x', 'title' => '']);

    expect($result['errors'])->toHaveKeys(['subtitle', 'title']);
});

it('leaves out empty fields and fields hidden by their conditions', function () {
    $fields = [
        ['handle' => 'layout', 'field' => ['type' => 'select', 'options' => ['list' => 'List', 'grid' => 'Grid']]],
        ['handle' => 'columns', 'field' => ['type' => 'integer', 'required' => true, 'if' => ['layout' => 'grid']]],
        ['handle' => 'note', 'field' => ['type' => 'text', 'unless' => ['layout' => 'grid']]],
        ['handle' => 'hint', 'field' => ['type' => 'text', 'if' => ['note' => 'not empty']]],
    ];

    expect(processContentFields($fields, ['layout' => 'list', 'columns' => 'not even a number', 'note' => 'Shown', 'hint' => 'Also shown']))
        ->toBe(['stored' => ['layout' => 'list', 'note' => 'Shown', 'hint' => 'Also shown'], 'errors' => []]);

    expect(processContentFields($fields, ['layout' => 'grid', 'note' => 'Hidden']))
        ->toBe(['stored' => null, 'errors' => ['columns' => ['Dieses Feld ist ein Pflichtfeld.']]]);

    expect(processContentFields($fields, ['layout' => 'grid', 'columns' => 3, 'note' => 'Hidden', 'hint' => 'Hidden too', 'empty' => null])['errors'])
        ->toBe(['empty' => ['Dieses Feld gibt es hier nicht.']]);

    expect(processContentFields($fields, ['layout' => 'grid', 'columns' => 3, 'note' => '', 'hint' => 'Hidden too'])['stored'])
        ->toBe(['layout' => 'grid', 'columns' => 3]);
});

it('accepts safe links and refuses unsafe ones', function (string $link, bool $valid) {
    $result = processContentFields([['handle' => 'link', 'field' => ['type' => 'link']]], ['link' => $link]);

    expect($result['errors'] === [])->toBe($valid);
})->with([
    'https' => ['https://www.moers.de/festival?day=1&stage=2', true],
    'mailto' => ['mailto:info@moers-festival.de', true],
    'tel' => ['tel:+492841201682', true],
    'javascript' => ['javascript:alert(1)', false],
    'mixed case javascript' => ['JaVaScript:alert(1)', false],
    'leading whitespace' => [' https://example.org', false],
    'entity-encoded scheme' => ['java&#115;cript:alert(1)', false],
    'entity in a URL' => ['https://example.org/?a=1&amp;b=2', false],
    'relative' => ['/news/1', false],
    'protocol-relative' => ['//evil.example', false],
    'data' => ['data:text/html;base64,PHNjcmlwdD4=', false],
    'http without host' => ['http:/example.org', false],
    'an entry of no catalog' => ['entry::not-a-uuid', false],
]);

it('only links to entries and posts of the organisation', function () {
    $owner = Organisation::factory()->create();
    $other = Organisation::factory()->create();
    app(ResourceCatalogs::class)->register('posts', new FakeCatalog($owner, ['17' => 'A post']));
    $fields = [['handle' => 'link', 'field' => ['type' => 'link']]];

    expect(processContentFields($fields, ['link' => 'post::17'], $owner)['stored'])->toBe(['link' => 'post::17'])
        ->and(processContentFields($fields, ['link' => 'post::17'], $other)['errors'])->toHaveKey('link')
        ->and(processContentFields($fields, ['link' => 'post::18'], $owner)['errors'])->toHaveKey('link');
});

it('refuses link targets with a trailing newline and does not count them as references', function (string $link) {
    $owner = Organisation::factory()->create();
    app(ResourceCatalogs::class)->register('posts', new FakeCatalog($owner, ['17' => 'A post']));
    $fields = ContentFixtures::fields([['handle' => 'link', 'field' => ['type' => 'link']]])->fields;

    expect(processContentFields([['handle' => 'link', 'field' => ['type' => 'link']]], ['link' => $link], $owner)['errors'])->toHaveKey('link')
        ->and(app(FieldPipeline::class)->references(['link' => $link], $fields, ContentFixtures::context($owner)))->toBe([]);
})->with([
    'post' => "post::17\n",
    'entry' => "entry::0b9c2b8e-6d1f-4c43-9a8e-0e6f3b1f2a10\n",
    'post with carriage return' => "post::17\r\n",
]);

it('validates entries against the catalogs and stores one id for max_items 1', function () {
    $owner = Organisation::factory()->create();
    $other = Organisation::factory()->create();
    app(ResourceCatalogs::class)->register('feeds', new FakeCatalog($owner, ['1' => 'Festival', '2' => 'Jazz'], 'feed'));
    $fields = [
        ['handle' => 'feeds', 'field' => ['type' => 'entries', 'collections' => ['feeds'], 'max_items' => 2]],
        ['handle' => 'feed', 'field' => ['type' => 'entries', 'collections' => ['feeds'], 'max_items' => 1]],
    ];

    expect(processContentFields($fields, ['feeds' => ['2', '1'], 'feed' => ['1']], $owner)['stored'])->toBe(['feeds' => ['2', '1'], 'feed' => '1'])
        ->and(processContentFields($fields, ['feed' => '2'], $owner)['stored'])->toBe(['feed' => '2'])
        ->and(processContentFields($fields, ['feeds' => ['1']], $other)['errors'])->toBe(['feeds' => ['Wähle Einträge dieser Organisation.']])
        ->and(processContentFields($fields, ['feeds' => ['1', '1']], $owner)['errors'])->toHaveKey('feeds')
        ->and(processContentFields($fields, ['feeds' => ['1', '2', '3']], $owner)['errors'])->toHaveKey('feeds')
        ->and(processContentFields($fields, ['feed' => ['1', '2']], $owner)['errors'])->toHaveKey('feed')
        ->and(processContentFields($fields, ['feeds' => [['id' => '1']]], $owner)['errors'])->toHaveKey('feeds');

    $unknown = [['handle' => 'items', 'field' => ['type' => 'entries', 'collections' => ['unregistered']]]];

    expect(processContentFields($unknown, ['items' => ['1']], $owner)['errors'])->toHaveKey('items');
});

it('accepts the supported rich text', function () {
    $body = [
        ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Programme']]],
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Doors open ', 'marks' => [['type' => 'bold'], ['type' => 'italic']]],
            ['type' => 'hardBreak'],
            ['type' => 'text', 'text' => 'tickets', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://moers-festival.de', 'target' => '_blank', 'rel' => 'noopener', 'class' => null]]]],
        ]],
        ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => bardParagraph('One')]]],
        ['type' => 'orderedList', 'attrs' => ['start' => 3, 'type' => null], 'content' => [
            ['type' => 'listItem', 'content' => [...bardParagraph('Two'), ['type' => 'bulletList', 'content' => [['type' => 'listItem', 'content' => bardParagraph('Nested')]]]]],
        ]],
        ['type' => 'paragraph'],
    ];

    expect(processContentFields([['handle' => 'body', 'field' => ['type' => 'bard']]], ['body' => $body])['stored'])->toBe(['body' => $body]);
});

it('refuses rich text outside the allowlist with errors at the node', function (array $body, string $path) {
    $result = processContentFields([['handle' => 'body', 'field' => ['type' => 'bard']]], ['body' => $body]);

    expect($result['errors'])->toHaveKey($path);
})->with([
    'a doc wrapper' => [['type' => 'doc', 'content' => bardParagraph('x')], 'body'],
    'a blockquote' => [[['type' => 'blockquote', 'content' => bardParagraph('x')]], 'body.0'],
    'a heading of level 1' => [[['type' => 'heading', 'attrs' => ['level' => 1], 'content' => []]], 'body.0.attrs'],
    'a heading of level 4' => [[['type' => 'heading', 'attrs' => ['level' => 4]]], 'body.0.attrs'],
    'a paragraph with alignment' => [[['type' => 'paragraph', 'attrs' => ['textAlign' => 'center']]], 'body.0.attrs'],
    'an image' => [[['type' => 'image', 'attrs' => ['src' => 'https://x.org/a.png']]], 'body.0'],
    'text at the top level' => [[['type' => 'text', 'text' => 'loose']], 'body.0'],
    'a list item outside a list' => [[['type' => 'paragraph', 'content' => [['type' => 'listItem']]]], 'body.0.content.0'],
    'an empty text node' => [[['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '']]]], 'body.0.content.0.text'],
    'an underline mark' => [bardParagraph('x', [['type' => 'underline']]), 'body.0.content.0.marks.0'],
    'a javascript link' => [bardParagraph('x', [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]), 'body.0.content.0.marks.0.attrs.href'],
    'a relative link' => [bardParagraph('x', [['type' => 'link', 'attrs' => ['href' => '/intern']]]), 'body.0.content.0.marks.0.attrs.href'],
    'a link with onclick' => [bardParagraph('x', [['type' => 'link', 'attrs' => ['href' => 'https://x.org', 'onclick' => 'x()']]]), 'body.0.content.0.marks.0.attrs'],
    'a bold mark with attributes' => [bardParagraph('x', [['type' => 'bold', 'attrs' => ['style' => 'x']]]), 'body.0.content.0.marks.0.attrs'],
]);

it('stores replicator rows with their ids and reports errors by row path', function () {
    $fields = [
        ['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => [
            'text' => ['fields' => [
                ['handle' => 'title', 'field' => ['type' => 'text', 'required' => true]],
                ['handle' => 'body', 'field' => ['type' => 'bard']],
            ]],
            'divider' => ['fields' => []],
        ]]],
        ['handle' => 'more', 'field' => ['type' => 'replicator', 'sets' => ['divider' => ['fields' => []]]]],
    ];

    $valid = processContentFields($fields, ['blocks' => [
        ['id' => 'a1', 'type' => 'text', 'title' => 'Hello', 'body' => bardParagraph('Hi')],
        ['id' => 'b_2-x', 'type' => 'divider', 'enabled' => false],
    ]]);

    expect($valid['stored'])->toBe(['blocks' => [
        ['id' => 'a1', 'type' => 'text', 'enabled' => true, 'title' => 'Hello', 'body' => bardParagraph('Hi')],
        ['id' => 'b_2-x', 'type' => 'divider', 'enabled' => false],
    ]]);

    $invalid = processContentFields($fields, [
        'blocks' => [
            ['id' => 'a1', 'type' => 'text', 'title' => 'Fine'],
            ['type' => 'divider'],
            ['id' => 'c3', 'type' => 'text', 'title' => '', 'body' => [['type' => 'blockquote']]],
            ['id' => 'd4', 'type' => 'video'],
            ['id' => 'e5', 'type' => 'divider', 'colour' => 'red'],
            ['id' => 'has space', 'type' => 'divider'],
            ['id' => 'f6', 'type' => 'divider', 'enabled' => 'yes'],
        ],
        'more' => [['id' => 'a1', 'type' => 'divider']],
    ]);

    expect($invalid['stored'])->toBeNull()
        ->and(array_keys($invalid['errors']))->toEqualCanonicalizing([
            'blocks.1.id',
            'blocks.2.title',
            'blocks.2.body.0',
            'blocks.3.type',
            'blocks.4.colour',
            'blocks.5.id',
            'blocks.6.enabled',
            'more.0.id',
        ]);
});

it('limits the number of replicator rows', function () {
    $fields = [['handle' => 'blocks', 'field' => ['type' => 'replicator', 'max_sets' => 1, 'sets' => ['divider' => ['fields' => []]]]]];

    expect(processContentFields($fields, ['blocks' => [['id' => 'a', 'type' => 'divider'], ['id' => 'b', 'type' => 'divider']]])['errors'])->toHaveKey('blocks')
        ->and(processContentFields($fields, ['blocks' => ['a' => ['id' => 'a', 'type' => 'divider']]])['errors'])->toHaveKey('blocks');
});

it('prepares, delivers and lists the references of values', function () {
    $owner = Organisation::factory()->create();
    app(ResourceCatalogs::class)->register('posts', new FakeCatalog($owner, ['17' => 'A post']));
    $blueprint = ContentFixtures::fields([
        ['handle' => 'featured', 'field' => ['type' => 'toggle', 'default' => true]],
        ['handle' => 'posts', 'field' => ['type' => 'entries', 'collections' => ['posts'], 'max_items' => 1]],
        ['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => ['banner' => ['fields' => [
            ['handle' => 'link', 'field' => ['type' => 'link']],
        ]]]]],
    ]);
    $context = ContentFixtures::context($owner);
    $pipeline = app(FieldPipeline::class);
    $stored = [
        'posts' => '17',
        'blocks' => [
            ['id' => 'a', 'type' => 'banner', 'enabled' => true, 'link' => 'post::17'],
            ['id' => 'b', 'type' => 'banner', 'enabled' => false, 'link' => 'https://example.org'],
        ],
    ];

    expect($pipeline->prepare($stored, $blueprint->fields, $context))->toBe([
        'featured' => true,
        'posts' => ['17'],
        'blocks' => $stored['blocks'],
    ])
        ->and($pipeline->deliver($stored, $blueprint->fields, $context))->toBe([
            'posts' => '17',
            'blocks' => [['id' => 'a', 'type' => 'banner', 'link' => 'post::17']],
        ])
        ->and($pipeline->references($stored, $blueprint->fields, $context))->toBe(['post::17'])
        ->and($pipeline->metadata($stored, $blueprint->fields, $context)['posts']['meta'])->toBe(['items' => [['id' => '17', 'title' => 'A post', 'resource' => 'posts']]]);
});
