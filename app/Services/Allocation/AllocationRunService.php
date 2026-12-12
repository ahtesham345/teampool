<?php

declare(strict_types=1);

namespace App\Services\Allocation;

use App\DTOs\MemberWeight;
use App\Models\AllocationLine;
use App\Models\AllocationRun;
use App\Services\Payments\ContributionService;
use App\Services\Pools\PoolService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Owns allocation_runs and allocation_lines. */
final class AllocationRunService
{
    public function __construct(
        private readonly AllocationService $allocator,
        private readonly PoolService $pools,
        private readonly ContributionService $contributions,
    ) {}

    /**
     * Create the next run for a pool from its paid contributions. If a run already
     * exists, the new one supersedes it and a reason is required.
     */
    public function create(int $poolId, int $createdBy, ?string $reason): AllocationRun
    {
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        try {
            return DB::transaction(function () use ($poolId, $createdBy, $reason): AllocationRun {
                $previous = $this->current($poolId);

                if ($previous !== null && $reason === null) {
                    throw ValidationException::withMessages(['reason' => 'A reason is required to supersede the current run.']);
                }

                $members = $this->pools->membersForAllocation($poolId);
                if ($members === []) {
                    throw ValidationException::withMessages(['pool' => 'The pool has no members to allocate to.']);
                }

                $total = $this->contributions->paidTotalCentsForPool($poolId);
                $amounts = $this->allocator->allocate(
                    $total,
                    array_map(static fn (MemberWeight $m): array => ['id' => $m->id, 'weight' => $m->weight], $members),
                );

                $run = (new AllocationRun)->forceFill([
                    'pool_id' => $poolId,
                    'sequence' => ($previous->sequence ?? 0) + 1,
                    'supersedes_id' => $previous?->id,
                    'reason' => $reason,
                    'total_cents' => $total,
                    'inputs' => [
                        'total_cents' => $total,
                        'members' => array_map(static fn (MemberWeight $m): array => $m->toArray(), $members),
                    ],
                    'created_by' => $createdBy,
                ]);
                $run->save();

                AllocationLine::query()->insert(array_map(static fn (MemberWeight $m): array => [
                    'allocation_run_id' => $run->id,
                    'member_id' => $m->id,
                    'weight' => $m->weight,
                    'amount_cents' => $amounts[$m->id],
                ], $members));

                return $run->load(['lines', 'supersededBy']);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new AllocationRunConflictException('Concurrent allocation run for pool '.$poolId, previous: $e);
        }
    }

    public function current(int $poolId): ?AllocationRun
    {
        return AllocationRun::query()
            ->where('pool_id', $poolId)
            ->orderByDesc('sequence')
            ->with(['lines', 'supersededBy'])
            ->first();
    }

    /** @return Collection<int, AllocationRun> newest first */
    public function history(int $poolId): Collection
    {
        return AllocationRun::query()
            ->where('pool_id', $poolId)
            ->orderByDesc('sequence')
            ->with(['lines', 'supersededBy'])
            ->get();
    }
}
