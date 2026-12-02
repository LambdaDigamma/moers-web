<?php

namespace Modules\Festival\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\Festival\Http\Requests\AppConfigRequest;
use Modules\Festival\Http\Resources\AppConfigResource;
use OpenApi\Attributes as OA;

class AppConfigController extends Controller
{
    #[OA\Get(
        path: '/v2/festival/app-config',
        operationId: 'festival.v2.app-config.show',
        summary: 'Settings the app reads at launch.',
        tags: ['App'],
        parameters: [new OA\QueryParameter(name: 'platform', required: true, schema: new OA\Schema(type: 'string', enum: ['ios', 'android']))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(required: ['data'], properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/AppConfig'),
            ])),
            new OA\Response(ref: '#/components/responses/ValidationFailed', response: 422),
        ],
    )]
    public function show(AppConfigRequest $request): AppConfigResource
    {
        return new AppConfigResource(config('festival.app_update.'.$request->validated('platform')));
    }
}
