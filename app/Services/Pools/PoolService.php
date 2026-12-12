<?php

declare(strict_types=1);

namespace App\Services\Pools;

use App\DTOs\MemberWeight;
use App\Models\Member;
use App\Models\Pool;

/** Owns the pools and members tables. */
final class PoolService
{
    /** @return list<MemberWeight> ordered by member id */
    public function membersForAllocation(int $poolId): array
    {
        return Member::query()
            ->where('pool_id', $poolId)
            ->orderBy('id')
            ->get(['id', 'name', 'weight'])
            ->map(static fn (Member $m): MemberWeight => new MemberWeight($m->id, $m->name, $m->weight))
            ->all();
    }

    /**
     * @param  list<int>  $poolIds
     * @return array<int, string> pool id => name
     */
    public function namesByIds(array $poolIds): array
    {
        return Pool::query()->whereKey($poolIds)->pluck('name', 'id')->all();
    }
}
