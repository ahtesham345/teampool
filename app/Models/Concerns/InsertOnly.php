<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\InsertOnlyViolation;

/**
 * App-level guard for insert-only records. Query-builder updates/deletes skip model
 * events; those are stopped by the DB triggers instead.
 */
trait InsertOnly
{
    public static function bootInsertOnly(): void
    {
        static::updating(static fn () => throw new InsertOnlyViolation(static::class.' records cannot be updated.'));
        static::deleting(static fn () => throw new InsertOnlyViolation(static::class.' records cannot be deleted.'));
    }
}
