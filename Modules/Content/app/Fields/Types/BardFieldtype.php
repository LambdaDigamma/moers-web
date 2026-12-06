<?php

namespace Modules\Content\Fields\Types;

use Illuminate\Validation\ValidationException;
use Modules\Content\Exceptions\InvalidContentDefinition;
use Modules\Content\Fields\FieldContext;
use Modules\Content\Fields\FieldPipeline;
use Modules\Content\Fields\Fieldtype;
use Modules\Content\Fields\SafeUrl;

/**
 * Rich text as a list of ProseMirror nodes (without a `doc` wrapper). Only what the apps render
 * is accepted: paragraphs, headings of level 2 and 3, bullet and ordered lists, hard breaks and
 * text, marked bold, italic or as a link to an absolute http(s), mailto: or tel: URL.
 */
class BardFieldtype extends Fieldtype
{
    public const array BLOCK_NODES = ['paragraph', 'heading', 'bulletList', 'orderedList'];

    public const array INLINE_NODES = ['text', 'hardBreak'];

    public const array MARKS = ['bold', 'italic', 'link'];

    private const int MAX_DEPTH = 12;

    private const int MAX_NODES = 5000;

    /**
     * @var array<string, list<string>>
     */
    private const array CHILDREN = [
        'paragraph' => self::INLINE_NODES,
        'heading' => self::INLINE_NODES,
        'bulletList' => ['listItem'],
        'orderedList' => ['listItem'],
        'listItem' => ['paragraph', 'bulletList', 'orderedList'],
    ];

    public function configKeys(): array
    {
        return ['character_limit'];
    }

    public function compileConfig(array $config, string $context): array
    {
        if (array_key_exists('character_limit', $config) && (! is_int($config['character_limit']) || $config['character_limit'] < 1)) {
            throw InvalidContentDefinition::at($context.'.character_limit', 'Expected a positive whole number.');
        }

        return $config;
    }

    public function metadata(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): array
    {
        return ['nodes' => [...self::BLOCK_NODES, 'listItem', ...self::INLINE_NODES], 'marks' => self::MARKS];
    }

    public function process(mixed $value, array $field, FieldContext $context, FieldPipeline $pipeline): mixed
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->invalid($context, 'Use a list of rich text nodes.');
        }

        $errors = [];
        $count = 0;
        $this->checkNodes($value, self::BLOCK_NODES, $context->path, 0, $errors, $count);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $limit = $field['config']['character_limit'] ?? null;

        if ($limit !== null && mb_strlen($this->text($value)) > $limit) {
            $this->invalid($context, "Use at most {$limit} characters.");
        }

        return $value;
    }

    /**
     * The plain text of the nodes.
     *
     * @param  list<mixed>  $nodes
     */
    public function text(array $nodes): string
    {
        $text = '';

        foreach ($nodes as $node) {
            if (is_array($node)) {
                $text .= is_string($node['text'] ?? null) ? $node['text'] : $this->text(is_array($node['content'] ?? null) ? $node['content'] : []);
            }
        }

        return $text;
    }

    /**
     * @param  array<array-key, mixed>  $nodes
     * @param  list<string>  $allowed
     * @param  array<string, list<string>>  $errors
     */
    private function checkNodes(array $nodes, array $allowed, string $path, int $depth, array &$errors, int &$count): void
    {
        if ($depth > self::MAX_DEPTH) {
            $errors[$path][] = 'The text is nested too deeply.';

            return;
        }

        foreach ($nodes as $index => $node) {
            $nodePath = $path.'.'.$index;

            if (++$count > self::MAX_NODES) {
                $errors[$nodePath][] = 'The text is too long.';

                return;
            }

            if (! is_array($node) || array_is_list($node) || ! is_string($node['type'] ?? null)) {
                $errors[$nodePath][] = 'Use a rich text node.';

                continue;
            }

            $type = $node['type'];

            if (! in_array($type, $allowed, true)) {
                $errors[$nodePath][] = "A {$type} node is not allowed here.";

                continue;
            }

            $this->checkNode($node, $type, $nodePath, $depth, $errors, $count);
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, list<string>>  $errors
     */
    private function checkNode(array $node, string $type, string $path, int $depth, array &$errors, int &$count): void
    {
        $allowedKeys = match ($type) {
            'text' => ['type', 'text', 'marks'],
            'hardBreak' => ['type'],
            'heading', 'orderedList' => ['type', 'attrs', 'content'],
            default => ['type', 'content'],
        };

        foreach (array_diff(array_keys($node), $allowedKeys) as $key) {
            $errors[$path.'.'.$key][] = "A {$type} node cannot have {$key}.";
        }

        if ($type === 'text') {
            if (! is_string($node['text'] ?? null) || $node['text'] === '') {
                $errors[$path.'.text'][] = 'A text node needs text.';
            }

            $this->checkMarks($node['marks'] ?? [], $path.'.marks', $errors);

            return;
        }

        if ($type === 'heading') {
            $attributes = $node['attrs'] ?? null;

            if (! is_array($attributes) || array_keys($attributes) !== ['level'] || ! in_array($attributes['level'], [2, 3], true)) {
                $errors[$path.'.attrs'][] = 'Headings must have level 2 or 3.';
            }
        }

        if ($type === 'orderedList' && array_key_exists('attrs', $node)) {
            $attributes = $node['attrs'];

            if (! is_array($attributes)
                || array_diff(array_keys($attributes), ['start', 'type']) !== []
                || (array_key_exists('start', $attributes) && (! is_int($attributes['start']) || $attributes['start'] < 1))
                || ($attributes['type'] ?? null) !== null) {
                $errors[$path.'.attrs'][] = 'An ordered list can only have a positive start number.';
            }
        }

        if ($type === 'hardBreak') {
            return;
        }

        $content = $node['content'] ?? [];

        if (! is_array($content) || ! array_is_list($content)) {
            $errors[$path.'.content'][] = 'Use a list of nodes.';

            return;
        }

        $this->checkNodes($content, self::CHILDREN[$type], $path.'.content', $depth + 1, $errors, $count);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function checkMarks(mixed $marks, string $path, array &$errors): void
    {
        if (! is_array($marks) || ! array_is_list($marks)) {
            $errors[$path][] = 'Use a list of marks.';

            return;
        }

        foreach ($marks as $index => $mark) {
            $markPath = $path.'.'.$index;
            $type = is_array($mark) ? ($mark['type'] ?? null) : null;

            if (! in_array($type, self::MARKS, true)) {
                $errors[$markPath][] = 'This text format is not allowed.';

                continue;
            }

            if (array_diff(array_keys($mark), ['type', 'attrs']) !== []) {
                $errors[$markPath][] = 'A mark can only have a type and attributes.';

                continue;
            }

            $attributes = $mark['attrs'] ?? [];

            if ($type !== 'link') {
                if ($attributes !== [] && $attributes !== null) {
                    $errors[$markPath.'.attrs'][] = "A {$type} mark has no attributes.";
                }

                continue;
            }

            if (! is_array($attributes) || array_diff(array_keys($attributes), ['href', 'target', 'rel', 'class']) !== []) {
                $errors[$markPath.'.attrs'][] = 'A link can only have href, target, rel and class.';

                continue;
            }

            if (! SafeUrl::check($attributes['href'] ?? null)) {
                $errors[$markPath.'.attrs.href'][] = 'Use an absolute http(s), mailto: or tel: URL.';
            }

            if (! in_array($attributes['target'] ?? null, [null, '_blank'], true)
                || ! (($attributes['rel'] ?? null) === null || is_string($attributes['rel']))
                || ($attributes['class'] ?? null) !== null) {
                $errors[$markPath.'.attrs'][] = 'This link setting is not allowed.';
            }
        }
    }
}
