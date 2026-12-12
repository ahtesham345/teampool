<?php

declare(strict_types=1);

namespace App\Services\Allocation;

final class AllocationService
{
    /**
     * Split $totalCents between members by weight (largest remainder method).
     *
     * @param  array<int, array{id: int, weight?: int|null}>  $members
     * @return array<int, int> member id => cents
     *
     * @throws InvalidAllocationException
     */
    public function allocate(int $totalCents, array $members): array
    {
        if ($totalCents < 0) {
            throw new InvalidAllocationException('Total amount must not be negative.');
        }

        if ($members === []) {
            return [];
        }

        $weights = $this->normalizeWeights($members);
        $totalWeight = $this->sum($weights);

        if ($totalWeight === 0) {
            $weights = array_map(static fn (int $w): int => 1, $weights);
            $totalWeight = count($weights);
        }

        $shares = [];
        $remainders = [];
        $assigned = 0;

        foreach ($weights as $id => $weight) {
            $product = $totalCents * $weight;

            if (! is_int($product)) {
                throw new InvalidAllocationException('Amount too large to allocate safely.');
            }

            $shares[$id] = intdiv($product, $totalWeight);
            $remainders[$id] = $product % $totalWeight;
            $assigned += $shares[$id];
        }

        $leftover = $totalCents - $assigned;

        $ids = array_keys($remainders);
        usort(
            $ids,
            static fn (int $a, int $b): int => [$remainders[$b], $a] <=> [$remainders[$a], $b]
        );

        foreach (array_slice($ids, 0, $leftover) as $id) {
            $shares[$id]++;
        }

        return $shares;
    }

    /**
     * @param  array<int, array{id: int, weight?: int|null}>  $members
     * @return array<int, int> id => weight
     */
    private function normalizeWeights(array $members): array
    {
        $weights = [];

        foreach ($members as $member) {
            $id = $member['id'] ?? null;
            $weight = $member['weight'] ?? 0;

            if (! is_int($id)) {
                throw new InvalidAllocationException('Member id must be an integer.');
            }
            if (array_key_exists($id, $weights)) {
                throw new InvalidAllocationException("Duplicate member id {$id}.");
            }
            if (! is_int($weight)) {
                throw new InvalidAllocationException("Weight for member {$id} must be an integer.");
            }
            if ($weight < 0) {
                throw new InvalidAllocationException("Weight for member {$id} must not be negative.");
            }

            $weights[$id] = $weight;
        }

        return $weights;
    }

    /** @param array<int, int> $weights */
    private function sum(array $weights): int
    {
        $sum = array_sum($weights);

        if (! is_int($sum)) {
            throw new InvalidAllocationException('Total weight too large.');
        }

        return $sum;
    }
}
