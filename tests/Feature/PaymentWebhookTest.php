<?php

declare(strict_types=1);

use App\Enums\ContributionStatus;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\Contribution;
use App\Models\WebhookEvent;
use App\Services\Payments\WebhookService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

function webhookBody(string $id, string $type, string $reference, int $amount = 2500): string
{
    return json_encode([
        'id' => $id,
        'type' => $type,
        'created' => 1765400000,
        'data' => ['contribution_id' => $reference, 'amount_cents' => $amount],
    ], JSON_THROW_ON_ERROR);
}

function postWebhook(string $body, ?string $signature = null): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];
    $signature ??= hash_hmac('sha256', $body, 'test-webhook-secret');
    if ($signature !== '') {
        $server['HTTP_X_SIGNATURE'] = $signature;
    }

    return test()->call('POST', '/webhooks/payments', [], [], [], $server, $body);
}

beforeEach(function () {
    $this->contribution = Contribution::factory()->create(['reference' => 'c_456', 'amount_cents' => 2500]);
});

it('marks the contribution paid for a valid event', function () {
    postWebhook(webhookBody('evt_1', 'payment.succeeded', 'c_456'))->assertOk();

    expect($this->contribution->refresh()->status)->toBe(ContributionStatus::Paid)
        ->and($this->contribution->paid_at)->not->toBeNull()
        ->and(WebhookEvent::sole()->outcome)->toBe('paid');
});

it('responds 200 and defers processing to a queued job', function () {
    Queue::fake();

    postWebhook(webhookBody('evt_1', 'payment.succeeded', 'c_456'))->assertOk();

    Queue::assertPushed(ProcessPaymentWebhook::class, 1);
    expect($this->contribution->refresh()->status)->toBe(ContributionStatus::Pending);
});

it('rejects a bad signature with 401 before storing anything', function (string $signature) {
    Queue::fake();

    postWebhook(webhookBody('evt_1', 'payment.succeeded', 'c_456'), $signature)->assertUnauthorized();

    Queue::assertNothingPushed();
    expect(WebhookEvent::count())->toBe(0)
        ->and($this->contribution->refresh()->status)->toBe(ContributionStatus::Pending);
})->with([
    'missing' => '',
    'garbage' => 'not-a-signature',
    'wrong secret' => fn () => hash_hmac('sha256', webhookBody('evt_1', 'payment.succeeded', 'c_456'), 'wrong'),
    'signed for another body' => fn () => hash_hmac('sha256', webhookBody('evt_1', 'payment.succeeded', 'c_456', 1), 'test-webhook-secret'),
]);

it('verifies the raw body, so re-encoded JSON with the same data fails', function () {
    $body = webhookBody('evt_1', 'payment.succeeded', 'c_456');
    $signature = hash_hmac('sha256', $body, 'test-webhook-secret');

    postWebhook(json_encode(json_decode($body), JSON_PRETTY_PRINT), $signature)->assertUnauthorized();
});

it('processes a duplicate event only once', function () {
    Queue::fake();
    $body = webhookBody('evt_1', 'payment.succeeded', 'c_456');

    postWebhook($body)->assertOk();
    postWebhook($body)->assertOk();

    Queue::assertPushed(ProcessPaymentWebhook::class, 1);
    expect(WebhookEvent::count())->toBe(1);
});

it('keeps a contribution refunded when the refund arrives before the success', function () {
    postWebhook(webhookBody('evt_r', 'payment.refunded', 'c_456'))->assertOk();
    postWebhook(webhookBody('evt_s', 'payment.succeeded', 'c_456'))->assertOk();

    expect($this->contribution->refresh()->status)->toBe(ContributionStatus::Refunded)
        ->and(WebhookEvent::where('event_id', 'evt_s')->sole()->outcome)->toBe('ignored_already_refunded');
});

it('refunds a paid contribution', function () {
    postWebhook(webhookBody('evt_s', 'payment.succeeded', 'c_456'))->assertOk();
    postWebhook(webhookBody('evt_r', 'payment.refunded', 'c_456'))->assertOk();

    expect($this->contribution->refresh()->status)->toBe(ContributionStatus::Refunded);
});

it('is a no-op when the same stored event is processed twice (job retry)', function () {
    Queue::fake();
    postWebhook(webhookBody('evt_r', 'payment.refunded', 'c_456'))->assertOk();
    $id = WebhookEvent::sole()->id;

    app(WebhookService::class)->process($id);
    $refundedAt = $this->contribution->refresh()->refunded_at;
    $this->travel(5)->minutes();
    app(WebhookService::class)->process($id);

    expect($this->contribution->refresh()->refunded_at->equalTo($refundedAt))->toBeTrue();
});

it('does not mark paid when the amount does not match', function () {
    postWebhook(webhookBody('evt_1', 'payment.succeeded', 'c_456', 9999))->assertOk();

    expect($this->contribution->refresh()->status)->toBe(ContributionStatus::Pending)
        ->and(WebhookEvent::sole()->outcome)->toBe('amount_mismatch');
});

it('accepts but ignores events for unknown contributions', function () {
    postWebhook(webhookBody('evt_1', 'payment.succeeded', 'c_unknown'))->assertOk();

    expect(WebhookEvent::sole()->outcome)->toBe('unknown_contribution');
});

it('rejects a validly signed but malformed payload with 422', function (array $payload) {
    postWebhook(json_encode($payload))->assertStatus(422);

    expect(WebhookEvent::count())->toBe(0);
})->with([
    'unknown type' => [['id' => 'e', 'type' => 'payment.stolen', 'created' => 1, 'data' => ['contribution_id' => 'c_456', 'amount_cents' => 1]]],
    'float amount' => [['id' => 'e', 'type' => 'payment.succeeded', 'created' => 1, 'data' => ['contribution_id' => 'c_456', 'amount_cents' => 25.5]]],
    'negative amount' => [['id' => 'e', 'type' => 'payment.succeeded', 'created' => 1, 'data' => ['contribution_id' => 'c_456', 'amount_cents' => -5]]],
    'missing id' => [['type' => 'payment.succeeded', 'created' => 1, 'data' => ['contribution_id' => 'c_456', 'amount_cents' => 1]]],
    'missing data' => [['id' => 'e', 'type' => 'payment.succeeded', 'created' => 1]],
]);

it('refuses all webhooks when the secret is not configured', function () {
    config(['services.payments.webhook_secret' => '']);
    $body = webhookBody('evt_1', 'payment.succeeded', 'c_456');

    postWebhook($body, hash_hmac('sha256', $body, ''))->assertStatus(500);
    expect(WebhookEvent::count())->toBe(0);
});

it('rate limits the endpoint', function () {
    for ($i = 0; $i < 120; $i++) {
        postWebhook('{}', 'bad')->assertUnauthorized();
    }

    postWebhook('{}', 'bad')->assertTooManyRequests();
});
