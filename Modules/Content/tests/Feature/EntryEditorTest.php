<?php

use Modules\Content\Data\EntryEditorData;
use Modules\Content\Entries\EntryEditor;
use Modules\Content\Entries\EntryRepository;
use Modules\Content\Revisions\EntryRevisions;
use Modules\Management\Models\Organisation;

it('describes an origin entry with its working copy for the editor', function () {
    $organisation = Organisation::factory()->create();
    $entry = app(EntryRepository::class)->create($organisation, 'pages', ['title' => 'Programm', 'slug' => 'programm'], true);
    $entry = app(EntryRevisions::class)->save($entry, ['title' => 'Programm (Entwurf)', 'slug' => 'programm'], 1);

    $data = app(EntryEditor::class)->data($entry);
    $array = $data->toArray();

    expect($data)->toBeInstanceOf(EntryEditorData::class)
        ->and($array)->toMatchArray([
            'id' => $entry->id,
            'collection' => 'pages',
            'site' => 'de',
            'originId' => null,
            'originValues' => null,
            'overriddenFields' => [],
            'version' => 2,
            'published' => true,
            'hasWorkingCopy' => true,
        ])
        ->and($array['values'])->toBe(['title' => 'Programm (Entwurf)', 'blocks' => [], 'slug' => 'programm'])
        ->and(array_column($array['sites'], 'handle'))->toBe(['de', 'en'])
        ->and($array['sites'][0])->toMatchArray(['entryId' => $entry->id, 'isOrigin' => true, 'published' => true])
        ->and($array['blueprint']['tabs'][0]['sections'][0]['fields'][1])->toMatchArray(['handle' => 'blocks', 'type' => 'replicator'])
        ->and(array_column($array['blueprint']['tabs'][0]['sections'][0]['fields'][1]['sets'], 'handle'))->toBe(['feed_section', 'posts', 'text', 'banner'])
        ->and($array['blueprint']['tabs'][0]['sections'][0]['fields'][1]['sets'][2])->toMatchArray([
            'handle' => 'text',
            'group' => 'content',
            'icon' => 'text',
        ])
        ->and(array_column($array['blueprint']['tabs'][0]['sections'][0]['fields'][1]['sets'][2]['fields'], 'handle'))->toBe(['heading', 'body'])
        ->and($array['meta']['title'])->toMatchArray(['path' => 'title', 'inherited' => false, 'readOnly' => false, 'required' => true]);
});

it('shows a localization what it inherits and what it overrides', function () {
    $repository = app(EntryRepository::class);
    $origin = $repository->create(Organisation::factory()->create(), 'pages', [
        'title' => 'Programm',
        'slug' => 'programm',
        'blocks' => [['id' => 'intro', 'type' => 'text', 'body' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hallo']]]]]],
    ]);
    $english = $repository->localization($origin, 'en');
    $english = $repository->save($english, ['title' => 'Programme'], 1);

    $array = app(EntryEditor::class)->data($english)->toArray();

    expect($array['originId'])->toBe($origin->id)
        ->and($array['overriddenFields'])->toBe(['title'])
        ->and($array['values']['title'])->toBe('Programme')
        ->and($array['values']['blocks'][0]['id'])->toBe('intro')
        ->and($array['originValues']['title'])->toBe('Programm')
        ->and($array['meta']['title']['inherited'])->toBeFalse()
        ->and($array['meta']['blocks']['inherited'])->toBeTrue()
        ->and($array['meta']['blocks']['meta']['rows'])->toHaveKey('intro')
        ->and($array['sites'][1])->toMatchArray(['handle' => 'en', 'entryId' => $english->id, 'isOrigin' => false]);
});
