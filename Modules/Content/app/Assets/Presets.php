<?php

namespace Modules\Content\Assets;

use InvalidArgumentException;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;

/**
 * The image presets of `config('content.presets')`, made with spatie/image: `w`, `h`, `fit`
 * (max, contain, crop, fill) and optionally `q`. A preset never enlarges with `max`.
 */
final readonly class Presets
{
    /**
     * @param  array<string, array{w?: int, h?: int, fit?: string, q?: int}>  $presets
     */
    public function __construct(private array $presets) {}

    public function has(string $preset): bool
    {
        return array_key_exists($preset, $this->presets);
    }

    /**
     * Writes the preset of a local image file to another local file.
     *
     * @return array{width: int, height: int}
     */
    public function apply(string $preset, string $source, string $target): array
    {
        $definition = $this->presets[$preset] ?? throw new InvalidArgumentException("There is no preset '{$preset}'.");

        $image = Image::load($source)->fit(
            $this->fit($definition['fit'] ?? 'max'),
            $definition['w'] ?? null,
            $definition['h'] ?? null,
        );

        if (isset($definition['q'])) {
            $image->quality($definition['q']);
        }

        $image->save($target);

        return $this->dimensions($target);
    }

    /**
     * @return array{width: int, height: int}
     */
    public function dimensions(string $file): array
    {
        $size = @getimagesize($file);

        if ($size === false) {
            throw new InvalidArgumentException('The file is not an image.');
        }

        return ['width' => $size[0], 'height' => $size[1]];
    }

    private function fit(string $fit): Fit
    {
        return match ($fit) {
            'max' => Fit::Max,
            'contain' => Fit::Contain,
            'crop' => Fit::Crop,
            'fill' => Fit::Fill,
            default => throw new InvalidArgumentException("The fit '{$fit}' is not supported."),
        };
    }
}
