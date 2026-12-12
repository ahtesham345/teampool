<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/payments', PaymentWebhookController::class)
    ->middleware(['throttle:webhooks', VerifyWebhookSignature::class])
    ->name('webhooks.payments');
