<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;

// Stateless (no session, no CSRF). Rate limit first, then the signature check.
Route::post('/webhooks/payments', PaymentWebhookController::class)
    ->middleware(['throttle:webhooks', VerifyWebhookSignature::class])
    ->name('webhooks.payments');
