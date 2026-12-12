<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Owned by App\Services\Allocation. Insert-only; created only via AllocationRunService. */
class AllocationRun extends Model
{
    use InsertOnly;

    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'total_cents' => 'integer',
            'inputs' => 'array',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AllocationLine::class)->orderBy('member_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }

    public function isSuperseded(): bool
    {
        return $this->supersededBy !== null;
    }
}
