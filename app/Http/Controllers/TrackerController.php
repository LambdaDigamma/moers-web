<?php

namespace App\Http\Controllers;

use App\Models\Tracker;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class TrackerController extends Controller
{
    #[OA\Get(
        path: '/v2/tracker',
        operationId: 'v2.tracker.index',
        summary: 'All registered trackers.',
        tags: ['Tracker'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/Tracker'))),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function index(): JsonResponse
    {
        return response()->json(
            Tracker::query()
                ->orderBy('id')
                ->get()
        );
    }
}
