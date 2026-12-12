<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\DTOs\PaymentWebhookData;
use App\Enums\WebhookEventType;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class WebhookService
{
    public function __construct(private readonly ContributionService $contributions) {}

    /**
     * Store the event. The UNIQUE index on event_id is the idempotency gate.
     *
     * @return int|null the stored event's id, or null if this event id was already received
     */
    public function record(PaymentWebhookData $data): ?int
    {
        $event = (new WebhookEvent)->forceFill([
            'event_id' => $data->eventId,
            'type' => $data->type,
            'contribution_reference' => $data->contributionReference,
            'amount_cents' => $data->amountCents,
            'provider_created_at' => Carbon::createFromTimestamp($data->createdAt),
        ]);

        try {
            $event->save();
        } catch (UniqueConstraintViolationException) {
            Log::info('Duplicate payment webhook ignored.', ['event_id' => $data->eventId]);

            return null;
        }

        return $event->id;
    }

    /**
     * Apply a stored event exactly once. The claim (processed_at) and the status change
     * commit together, so a failed attempt can be retried and a repeated job is a no-op.
     */
    public function process(int $webhookEventId): void
    {
        DB::transaction(function () use ($webhookEventId): void {
            $claimed = WebhookEvent::query()
                ->whereKey($webhookEventId)
                ->whereNull('processed_at')
                ->update(['processed_at' => now()]);

            if ($claimed === 0) {
                return;
            }

            $event = WebhookEvent::query()->findOrFail($webhookEventId);

            $outcome = match ($event->type) {
                WebhookEventType::PaymentSucceeded => $this->contributions->markPaid($event->contribution_reference, $event->amount_cents),
                WebhookEventType::PaymentRefunded => $this->contributions->markRefunded($event->contribution_reference, $event->amount_cents),
            };

            $event->forceFill(['outcome' => $outcome])->save();

            Log::info('Payment webhook processed.', ['event_id' => $event->event_id, 'outcome' => $outcome]);
        });
    }
}
