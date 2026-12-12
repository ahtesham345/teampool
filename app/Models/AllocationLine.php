<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;

/** Owned by App\Services\Allocation. Insert-only. */
class AllocationLine extends Model
{
    use InsertOnly;

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'member_id' => 'integer',
            'weight' => 'integer',
            'amount_cents' => 'integer',
        ];
    }
}
