<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WebhookEventType;
use Illuminate\Database\Eloquent\Model;

/** Owned by App\Services\Payments. Created only via WebhookService::record(). */
class WebhookEvent extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'type' => WebhookEventType::class,
            'amount_cents' => 'integer',
            'provider_created_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
