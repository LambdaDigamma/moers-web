<?php

namespace Modules\Content\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Content\Models\Asset;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * An asset cannot be deleted while an entry, a working copy, a revision or a global set of its
 * organisation still refers to it. Deleting is never automatic.
 */
class AssetInUse extends ConflictHttpException
{
    public const string CODE = 'asset_in_use';

    public static function for(Asset $asset): self
    {
        return new self("The asset {$asset->reference()} is still used by content.");
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson()) {
            return null;
        }

        return response()->json([
            'message' => 'Das Bild wird noch verwendet und kann nicht gelöscht werden.',
            'code' => self::CODE,
        ], $this->getStatusCode());
    }
}
