<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Allocation runs and lines are insert-only. The models refuse updates/deletes, and
 * these triggers refuse them at the DB level too (covers query-builder writes, tinker, raw SQL).
 * Superseded status is derived (another run has supersedes_id = this id), so no row is ever updated.
 */
return new class extends Migration
{
    private const TABLES = ['allocation_runs', 'allocation_lines'];

    public function up(): void
    {
        Schema::create('allocation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pool_id')->constrained()->restrictOnDelete();
            // Linear history per pool: two concurrent runs cannot both become run N.
            $table->unsignedInteger('sequence');
            // A run can be superseded at most once, so history never forks.
            $table->foreignId('supersedes_id')->nullable()->unique()->constrained('allocation_runs')->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('total_cents');
            $table->json('inputs'); // snapshot: total + members with weights, enough to reproduce the run
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->unique(['pool_id', 'sequence']);
        });

        Schema::create('allocation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('allocation_run_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('member_id'); // snapshot value, not a FK: members may change later
            $table->unsignedInteger('weight');
            $table->unsignedBigInteger('amount_cents');

            $table->unique(['allocation_run_id', 'member_id']);
        });

        foreach (self::TABLES as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                DB::unprepared($this->triggerSql($table, $operation));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_{$operation}");
            }
        }
        Schema::dropIfExists('allocation_lines');
        Schema::dropIfExists('allocation_runs');
    }

    private function triggerSql(string $table, string $operation): string
    {
        $name = $table.'_no_'.strtolower($operation);
        $message = "{$table} is insert-only";

        return match (DB::getDriverName()) {
            'sqlite' => "CREATE TRIGGER {$name} BEFORE {$operation} ON {$table}
                BEGIN SELECT RAISE(ABORT, '{$message}'); END",
            'mysql', 'mariadb' => "CREATE TRIGGER {$name} BEFORE {$operation} ON {$table}
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'",
            default => throw new RuntimeException('Insert-only triggers are only defined for SQLite and MySQL.'),
        };
    }
};
