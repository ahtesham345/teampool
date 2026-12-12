<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PaymentWebhookRequest;
use App\Jobs\ProcessPaymentWebhook;
use App\Services\Payments\WebhookService;
use Illuminate\Http\JsonResponse;

final class PaymentWebhookController extends Controller
{
    public function __invoke(PaymentWebhookRequest $request, WebhookService $webhooks): JsonResponse
    {
        $eventId = $webhooks->record($request->toData());

        if ($eventId !== null) {
            ProcessPaymentWebhook::dispatch($eventId);
        }

        return response()->json(['received' => true]);
    }
}
