<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\ContributionStatus;
use App\Models\Contribution;

/**
 * Owns the contributions table. Status transitions are single conditional UPDATEs,
 * so two workers racing on the same contribution cannot both win:
 *   pending -> paid, pending|paid -> refunded. `refunded` is terminal.
 */
final class ContributionService
{
    public function markPaid(string $reference, int $amountCents): string
    {
        $contribution = Contribution::query()->where('reference', $reference)->first();

        if ($contribution === null) {
            return 'unknown_contribution';
        }
        if ($contribution->amount_cents !== $amountCents) {
            return 'amount_mismatch';
        }

        $updated = Contribution::query()
            ->whereKey($contribution->id)
            ->where('status', ContributionStatus::Pending)
            ->update(['status' => ContributionStatus::Paid, 'paid_at' => now()]);

        if ($updated === 1) {
            return 'paid';
        }

        // Lost the race or arrived late: never move a refunded contribution back to paid.
        return $contribution->refresh()->status === ContributionStatus::Refunded
            ? 'ignored_already_refunded'
            : 'already_paid';
    }

    /**
     * A refund is applied even when it arrives before the success event (or with a
     * different amount): excluding money from an allocation is the safe direction.
     */
    public function markRefunded(string $reference, int $amountCents): string
    {
        $contribution = Contribution::query()->where('reference', $reference)->first();

        if ($contribution === null) {
            return 'unknown_contribution';
        }

        $updated = Contribution::query()
            ->whereKey($contribution->id)
            ->where('status', '!=', ContributionStatus::Refunded)
            ->update(['status' => ContributionStatus::Refunded, 'refunded_at' => now()]);

        if ($updated === 0) {
            return 'already_refunded';
        }

        return $contribution->amount_cents === $amountCents ? 'refunded' : 'refunded_amount_mismatch';
    }

    public function paidTotalCentsForPool(int $poolId): int
    {
        return (int) Contribution::query()
            ->where('pool_id', $poolId)
            ->where('status', ContributionStatus::Paid)
            ->sum('amount_cents');
    }
}
