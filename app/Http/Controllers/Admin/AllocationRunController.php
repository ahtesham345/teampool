<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAllocationRunRequest;
use App\Http\Resources\AllocationRunResource;
use App\Models\Pool;
use App\Services\Allocation\AllocationRunService;
use Illuminate\Http\JsonResponse;

/** Routes are behind auth + can:admin. */
final class AllocationRunController extends Controller
{
    public function __construct(private readonly AllocationRunService $runs) {}

    public function index(Pool $pool): JsonResponse
    {
        $history = $this->runs->history($pool->id);

        return response()->json([
            'pool' => ['id' => $pool->id, 'name' => $pool->name],
            'current' => $history->isEmpty() ? null : new AllocationRunResource($history->first()),
            'history' => AllocationRunResource::collection($history),
        ]);
    }

    public function store(StoreAllocationRunRequest $request, Pool $pool): JsonResponse
    {
        $run = $this->runs->create($pool->id, (int) $request->user()->id, $request->validated('reason'));

        return (new AllocationRunResource($run))->response()->setStatusCode(201);
    }
}
