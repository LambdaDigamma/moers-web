<?php

namespace Modules\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Content\Models\Asset;
use Modules\Management\Models\Organisation;

/**
 * Writes asset rows without files. Use AssetRepository to upload real ones.
 *
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    protected $model = Asset::class;

    public function definition(): array
    {
        $filename = Str::slug(fake()->unique()->words(2, true));

        return [
            'organisation_id' => Organisation::factory(),
            'container' => 'pages',
            'folder' => '',
            'basename' => $filename.'.jpg',
            'filename' => $filename,
            'extension' => 'jpg',
            'path' => $filename.'.jpg',
            'meta' => [
                'size' => 1024,
                'last_modified' => now()->getTimestamp(),
                'width' => 800,
                'height' => 600,
                'mime_type' => 'image/jpeg',
                'data' => [],
            ],
            'version' => (string) Str::uuid(),
        ];
    }
}
