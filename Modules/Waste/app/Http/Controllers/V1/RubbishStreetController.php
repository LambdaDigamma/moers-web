<?php

namespace Modules\Waste\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Request;
use Modules\Waste\Models\RubbishStreet;

class RubbishStreetController extends Controller
{
    public function index(): JsonResponse
    {
        $queryTerm = trim((string) Request::get('q', ''));
        $data = RubbishStreet::query()
            ->when(! Request::has('all'), fn (Builder $query): Builder => $query->current())
            ->search($queryTerm)
            ->orderBy('name')
            ->get();

        return new JsonResponse(['data' => $data], 200);
    }

    public function show(RubbishStreet $street): JsonResponse
    {
        return new JsonResponse(['data' => $street->pickupItems()], 200);
    }
}
