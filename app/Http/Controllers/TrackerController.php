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
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(type: 'array', items: new OA\Items(ref: '#/components/schemas/Tracker'))),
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
