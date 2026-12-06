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
    private const string TARGET = '/^(entry|post)::([A-Za-z0-9_-]{1,100})$/';

    public function configKeys(): array
    {
        return ['collections'];
    }

    public function compileConfig(array $config, string $context): array
    {
        return ['collections' => YamlFile::assertHandleList($config['collections'] ?? ['pages'], $context.'.collections')];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_string($value)) {
            $this->invalid($context, 'Enter a link.');
        }

        if (preg_match(self::TARGET, $value, $matches) !== 1) {
            if (! SafeUrl::check($value)) {
                $this->invalid($context, 'Use an absolute http(s), mailto: or tel: URL, a page or a post.');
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

        $this->invalid($context, $kind === 'entry' ? 'Choose a page of this organisation.' : 'Choose a post of this organisation.');
    }

    public function references(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return is_string($value) && preg_match(self::TARGET, $value) === 1 ? [$value] : [];
    }
}
