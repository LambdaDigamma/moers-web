<?php

namespace Modules\Waste\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Request;
use Modules\Waste\Models\RubbishStreet;
use OpenApi\Attributes as OA;

class RubbishStreetController extends Controller
{
    #[OA\Get(
        path: '/v1/rubbish/streets',
        operationId: 'api.v1.rubbish.streets.index',
        summary: 'Streets of the current year, by name.',
        tags: ['Waste'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\QueryParameter(name: 'q', description: 'Filters streets by name. Umlauts and their transliterations match each other.', required: false, schema: new OA\Schema(type: 'string')), new OA\QueryParameter(name: 'all', description: 'When present, includes streets of past years.', required: false, allowEmptyValue: true, schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RubbishStreet'))])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
        ],
    )]
    public function index(): JsonResponse
    {
        $queryTerm = trim((string) Request::get('q', ''));
        $operator = config('database.default') === 'pgsql' ? 'ilike' : 'like';

        if (Request::has('all')) {
            $data = RubbishStreet::query()
                ->when($queryTerm !== '', function (Builder $query) use ($operator, $queryTerm) {
                    $query->where(function (Builder $innerQuery) use ($operator, $queryTerm) {
                        foreach ($this->searchVariants($queryTerm) as $variant) {
                            $innerQuery->orWhere('name', $operator, '%'.$variant.'%');
                        }
                    });
                })
                ->orderBy('name')
                ->get();
        } else {
            $data = RubbishStreet::query()
                ->current()
                ->when($queryTerm !== '', function (Builder $query) use ($operator, $queryTerm) {
                    $query->where(function (Builder $innerQuery) use ($operator, $queryTerm) {
                        foreach ($this->searchVariants($queryTerm) as $variant) {
                            $innerQuery->orWhere('name', $operator, '%'.$variant.'%');
                        }
                    });
                })
                ->orderBy('name')
                ->get();
        }

        return new JsonResponse(['data' => $data], 200);
    }

    #[OA\Get(
        path: '/v1/rubbish/streets/{street}/pickups',
        operationId: 'api.v1.rubbish.streets.pickups.index',
        summary: 'The upcoming waste pickups of a street.',
        tags: ['Waste'],
        security: [],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/MoersVersion'), new OA\Parameter(ref: '#/components/parameters/AcceptLanguage'),
            new OA\PathParameter(name: 'street', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', headers: [new OA\Header(header: 'Moers-Version', ref: '#/components/headers/MoersVersion'), new OA\Header(header: 'Content-Language', ref: '#/components/headers/ContentLanguage')], content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/RubbishPickupItem'))])),
            new OA\Response(ref: '#/components/responses/UnknownVersion', response: 400),
            new OA\Response(ref: '#/components/responses/NotFound', response: 404),
        ],
    )]
    public function show(RubbishStreet $street): JsonResponse
    {
        return new JsonResponse(['data' => $street->pickupItems()], 200);
    }

    /**
     * @return array<int, string>
     */
    protected function searchVariants(string $search): array
    {
        $variants = [$search];
        $replacements = [
            'ae' => 'ä',
            'oe' => 'ö',
            'ue' => 'ü',
            'ss' => 'ß',
            'ä' => 'ae',
            'ö' => 'oe',
            'ü' => 'ue',
            'ß' => 'ss',
        ];

        foreach ($replacements as $from => $to) {
            foreach ($variants as $variant) {
                $variants[] = str_ireplace($from, $to, $variant);
            }
        }

        return array_values(array_unique(array_filter($variants)));
    }
}
