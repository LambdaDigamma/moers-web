<?php

namespace Modules\Content\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * A save was made against an older version of an entry or global set: someone else saved in
 * between. Nothing was written, so the editor can keep what was typed and offer a reload.
 *
 * JSON requests get a 409 with the code `stale_entry`. Inertia reserves 409 for asset version
 * mismatches, so the page editor catches this exception and turns it into an error of its own.
 */
class StaleEntry extends ConflictHttpException
{
    public const string CODE = 'stale_entry';

    public static function for(string $id, int $expectedVersion): self
    {
        return new self("The content {$id} changed after version {$expectedVersion}. Reload it before saving again.");
    }

    public function errorCode(): string
    {
        return self::CODE;
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson() || $request->hasHeader('X-Inertia')) {
            return null;
        }

        return response()->json([
            'message' => 'Dieser Inhalt wurde inzwischen anderswo geändert. Lade ihn neu, bevor du erneut speicherst.',
            'code' => self::CODE,
        ], $this->getStatusCode());
    }
}
