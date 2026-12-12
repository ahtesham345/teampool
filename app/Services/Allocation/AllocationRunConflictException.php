<?php

declare(strict_types=1);

namespace App\Services\Allocation;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Another run for the same pool was created concurrently. */
final class AllocationRunConflictException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => 'Another allocation run was created at the same time. Reload and try again.'], 409);
    }
}
