<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Partner\UnitListAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Resources\V1\Partner\UnitResource;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Partner - Units')]
class PartnerUnitController extends Controller
{
    use ApiResponseTrait;

    /**
     * List every unit of the projects this token may read.
     *
     * Send the last response's ETag back as `If-None-Match` to get an empty 304
     * when nothing has changed.
     */
    public function index(Request $request, UnitListAction $action): JsonResponse
    {
        $units = $action->query(AuthenticateApiClient::client($request))->get();

        return $this->cacheable($request, $this->sendSuccess(UnitResource::collection($units)->resolve($request), 'Units retrieved successfully'));
    }

    /**
     * Show one unit of the projects this token may read.
     */
    public function show(Request $request, UnitListAction $action, int $id): JsonResponse
    {
        $unit = $action->query(AuthenticateApiClient::client($request))->find($id);
        if (! $unit) {
            return $this->sendNotFoundError('Unit not found');
        }

        return $this->cacheable($request, $this->sendSuccess(UnitResource::make($unit)->resolve($request), 'Unit retrieved successfully'));
    }

    private function cacheable(Request $request, JsonResponse $response): JsonResponse
    {
        $response->setEtag(hash('sha256', (string) $response->getContent()));
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
