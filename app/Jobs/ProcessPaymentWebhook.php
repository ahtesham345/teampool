<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Payments\WebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Carries only the stored event's id, so no payment data sits in the queue. */
final class ProcessPaymentWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public readonly int $webhookEventId) {}

    public function handle(WebhookService $webhooks): void
    {
        $webhooks->process($this->webhookEventId);
    }
}
