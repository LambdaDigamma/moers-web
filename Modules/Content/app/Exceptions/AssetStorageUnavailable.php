<?php

namespace Modules\Content\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/**
 * The disk of an asset container did not take a file. Nothing of the upload is kept, so the
 * editor can try again once the storage is back. It is still reported, as the storage is down.
 */
class AssetStorageUnavailable extends RuntimeException
{
    public const string CODE = 'asset_storage_unavailable';

    public static function writing(string $path, string $disk, ?Throwable $previous = null): self
    {
        return new self("Could not write {$path} to the disk {$disk}.", 0, $previous);
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson()) {
            return null;
        }

        return response()->json([
            'message' => 'Das Bild konnte gerade nicht gespeichert werden. Versuche es in ein paar Minuten noch einmal.',
            'code' => self::CODE,
        ], 503);
    }
}
