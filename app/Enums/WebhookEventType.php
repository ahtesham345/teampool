<?php

declare(strict_types=1);

namespace App\Enums;

enum WebhookEventType: string
{
    case PaymentSucceeded = 'payment.succeeded';
    case PaymentRefunded = 'payment.refunded';
}
