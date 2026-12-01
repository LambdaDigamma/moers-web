<?php

namespace Modules\Multimedia\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Multimedia\Models\RadioBroadcast;
use OpenApi\Attributes as OA;

class RadioBroadcastController extends Controller
{
    #[OA\Get(
        path: '/v1/radio-broadcasts',
        operationId: 'api.v1.radio-broadcasts.index',
        summary: 'Upcoming radio broadcasts.',
        tags: ['Multimedia'],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['message', 'data'], properties: [new OA\Property(property: 'message', type: 'string'), new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RadioBroadcast'))])),
        ],
    )]
    public function index(): JsonResponse
    {
        $radioBroadcasts = RadioBroadcast::query()
            ->upcoming()
            ->get();

        return new JsonResponse([
            'message' => 'Successfully loaded radio broadcasts.',
            'data' => $radioBroadcasts,
        ]);
    }

    #[OA\Get(
        path: '/v1/radio-broadcasts/{radioBroadcast}',
        operationId: 'api.v1.radio-broadcasts.show',
        summary: 'A radio broadcast.',
        tags: ['Multimedia'],
        parameters: [
            new OA\PathParameter(name: 'radioBroadcast', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['message', 'data'], properties: [new OA\Property(property: 'message', type: 'string'), new OA\Property(property: 'data', ref: '#/components/schemas/RadioBroadcast')])),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(RadioBroadcast $radioBroadcast): JsonResponse
    {
        return new JsonResponse([
            'message' => 'Successfully loaded radio broadcast.',
            'data' => $radioBroadcast,
        ]);
    }
}
