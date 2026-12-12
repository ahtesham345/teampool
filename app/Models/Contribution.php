<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContributionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Owned by App\Services\Payments. Status changes only through ContributionService,
 * so nothing here is mass assignable except the amount and reference at creation.
 */
class Contribution extends Model
{
    use HasFactory;

    protected $fillable = ['reference', 'amount_cents'];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'status' => ContributionStatus::class,
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pool(): BelongsTo
    {
        return $this->belongsTo(Pool::class);
    }
}
