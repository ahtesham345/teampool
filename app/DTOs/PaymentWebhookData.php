<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\WebhookEventType;

final readonly class PaymentWebhookData
{
    public function __construct(
        public string $eventId,
        public WebhookEventType $type,
        public int $createdAt,
        public string $contributionReference,
        public int $amountCents,
    ) {}
}
