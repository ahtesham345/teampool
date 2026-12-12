<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class MemberWeight
{
    public function __construct(
        public int $id,
        public string $name,
        public int $weight,
    ) {}

    /** @return array{id: int, name: string, weight: int} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'weight' => $this->weight];
    }
}
