<?php

namespace Modules\Content\Fields\Types;

use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\SafeUrl;
use Modules\Content\Support\YamlFile;

/**
 * A link: an absolute `http(s)`, `mailto:` or `tel:` URL, an entry of one of the field's
 * `collections` (`entry::{id}`, default `pages`) or a post (`post::{id}`). Entries and posts are
 * checked against the catalogs, so a link can only point at the organisation's own content.
 */
class LinkFieldtype extends Fieldtype
{
    private const string TARGET = '/^(entry|post)::([A-Za-z0-9_-]{1,100})$/D';

    public function configKeys(): array
    {
        return ['collections'];
    }

    public function compileConfig(array $config, string $context): array
    {
        return ['collections' => YamlFile::assertHandleList($config['collections'] ?? ['pages'], $context.'.collections')];
    }

    /**
     * The picked page or post, described for the editor: `{item: {id, title, resource}|null}`.
     */
    public function metadata(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        if (! is_string($value) || preg_match(self::TARGET, $value, $matches) !== 1) {
            return ['item' => null];
        }

        [, $kind, $id] = $matches;

        foreach ($kind === 'entry' ? $field['config']['collections'] : ['posts'] as $resource) {
            $item = $context->catalog($resource)?->describe($context->organisation, [$id], $context->site)[0] ?? null;

            if ($item !== null) {
                return ['item' => [...$item, 'resource' => $resource]];
            }
        }

        return ['item' => null];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_string($value)) {
            $this->invalid($context, 'Gib einen Link ein.');
        }

        if (preg_match(self::TARGET, $value, $matches) !== 1) {
            if (! SafeUrl::check($value)) {
                $this->invalid($context, 'Gib eine vollständige http(s)-, mailto:- oder tel:-Adresse ein oder wähle eine Seite oder einen Beitrag.');
            }

            return $value;
        }

        [, $kind, $id] = $matches;
        $resources = $kind === 'entry' ? $field['config']['collections'] : ['posts'];

        foreach ($resources as $resource) {
            $catalog = $context->catalog($resource);

            if ($catalog !== null && $catalog->owned($context->organisation, [$id]) === [$id]) {
                return $value;
            }
        }

        $this->invalid($context, $kind === 'entry' ? 'Wähle eine Seite dieser Organisation.' : 'Wähle einen Beitrag dieser Organisation.');
    }

    public function references(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return is_string($value) && preg_match(self::TARGET, $value) === 1 ? [$value] : [];
    }
}
