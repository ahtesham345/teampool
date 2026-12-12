<?php

declare(strict_types=1);

namespace App\DTOs;

/** The only contribution fields a fan's browser ever receives. */
final readonly class FanContribution
{
    public function __construct(
        public string $reference,
        public int $amountCents,
        public string $date,
        public string $status,
        public string $poolName,
    ) {}

    /** @return array{reference: string, amount_cents: int, date: string, status: string, pool_name: string} */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'amount_cents' => $this->amountCents,
            'date' => $this->date,
            'status' => $this->status,
            'pool_name' => $this->poolName,
        ];
    }
}
