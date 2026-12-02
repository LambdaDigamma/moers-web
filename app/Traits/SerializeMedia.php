<?php

namespace App\Traits;

use App\Models\Media;
use Illuminate\Support\Collection;

trait SerializeMedia
{
    /**
     * @param  Collection<int, Media>|null  $media  The media to serialize; all media of the model by default.
     * @return array{media_collections: array<string, mixed>}
     */
    public function serializeMediaCollections(?Collection $media = null): array
    {
        return [
            'media_collections' => ($media ?? $this->media)
                ->filter(fn (Media $media): bool => $media->existsOnDisk())
                ->groupBy('collection_name')
                ->toArray(),
        ];
    }
}
