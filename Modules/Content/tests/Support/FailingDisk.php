<?php

namespace Modules\Content\Tests\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;

/**
 * Wraps a faked disk so it refuses every write, the way a disk behaves while its object storage
 * is down: it returns false, or throws when the disk is configured to throw. Reads still work.
 */
final class FailingDisk extends FilesystemAdapter
{
    private bool $throws = false;

    public static function in(string $disk, bool $throws = false): self
    {
        $fake = Storage::disk($disk);
        $failing = new self($fake->getDriver(), $fake->getAdapter(), $fake->getConfig());
        $failing->throws = $throws;
        Storage::set($disk, $failing);

        return $failing;
    }

    /**
     * @param  string  $path
     * @param  mixed  $contents
     * @param  mixed  $options
     */
    public function put($path, $contents, $options = []): bool
    {
        if ($this->throws) {
            throw UnableToWriteFile::atLocation($path, 'The storage is unavailable.');
        }

        return false;
    }
}
