<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AllocationLine;
use App\Models\AllocationRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Admin-only view of a run. @mixin AllocationRun */
final class AllocationRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sequence' => $this->sequence,
            'status' => $this->isSuperseded() ? 'superseded' : 'current',
            'supersedes_id' => $this->supersedes_id,
            'superseded_by_id' => $this->supersededBy?->id,
            'reason' => $this->reason,
            'total_cents' => $this->total_cents,
            'inputs' => $this->inputs,
            'lines' => $this->lines->map(static fn (AllocationLine $line): array => [
                'member_id' => $line->member_id,
                'weight' => $line->weight,
                'amount_cents' => $line->amount_cents,
            ])->all(),
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
