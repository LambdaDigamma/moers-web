<?php

namespace Modules\Content\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Content\Database\Factories\AssetFactory;
use Modules\Management\Models\Concerns\BelongsToOrganisation;

/**
 * A file in an asset container of an organisation. Its id in content is `{container}::{path}`.
 * Write through AssetRepository, which stores the file, its presets and the meta.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $container
 * @property string $folder
 * @property string $basename
 * @property string $filename
 * @property string $extension
 * @property string $path
 * @property array{size?: int, last_modified?: int, width?: int, height?: int, mime_type?: string, data?: array{alt?: string, credits?: string, focus?: string}, presets?: array<string, array{width: int, height: int}>} $meta
 * @property string $version
 */
class Asset extends Model
{
    /** @use HasFactory<AssetFactory> */
    use BelongsToOrganisation, HasFactory;

    protected $table = 'assets_meta';

    protected $fillable = [
        'organisation_id',
        'container',
        'folder',
        'basename',
        'filename',
        'extension',
        'path',
        'meta',
        'version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /**
     * The id content uses to refer to the asset: `{container}::{path}`.
     */
    public function reference(): string
    {
        return $this->container.'::'.$this->path;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        return $this->meta['data'] ?? [];
    }

    /**
     * @return array{width: int, height: int}|null
     */
    public function presetSize(string $preset): ?array
    {
        return $this->meta['presets'][$preset] ?? null;
    }

    protected static function newFactory(): AssetFactory
    {
        return AssetFactory::new();
    }
}
