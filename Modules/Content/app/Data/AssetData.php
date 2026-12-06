<?php

namespace Modules\Content\Data;

use Modules\Content\Assets\AssetRepository;
use Modules\Content\Models\Asset;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An asset as the editor's picker shows it. `reference` is what an assets field stores
 * (`{container}::{path}`, the path alone in the field); `previewUrl` is the phone preset once it
 * exists. Both URLs change when the file is replaced.
 */
#[TypeScript]
final class AssetData extends Data
{
    public function __construct(
        public int $id,
        public string $reference,
        public string $container,
        public string $path,
        public string $basename,
        public string $url,
        public string $previewUrl,
        public ?int $width,
        public ?int $height,
        public ?int $size,
        public ?string $mimeType,
        public ?string $alt,
        public ?string $credits,
        public ?string $focus,
        public string $version,
        public ?int $lastModified,
    ) {}

    public static function fromAsset(Asset $asset, AssetRepository $assets): self
    {
        $data = $asset->data();

        return new self(
            id: $asset->id,
            reference: $asset->reference(),
            container: $asset->container,
            path: $asset->path,
            basename: $asset->basename,
            url: $assets->url($asset),
            previewUrl: $assets->url($asset, AssetRepository::DELIVERY_PRESET),
            width: $asset->meta['width'] ?? null,
            height: $asset->meta['height'] ?? null,
            size: $asset->meta['size'] ?? null,
            mimeType: $asset->meta['mime_type'] ?? null,
            alt: $data['alt'] ?? null,
            credits: $data['credits'] ?? null,
            focus: $data['focus'] ?? null,
            version: $asset->version,
            lastModified: $asset->meta['last_modified'] ?? null,
        );
    }
}
