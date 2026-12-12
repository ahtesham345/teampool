<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contributions', function (Blueprint $table) {
            $table->id();
            // Public id shared with the payment provider ("c_456"); never expose the numeric id.
            $table->string('reference', 64)->unique();
            $table->foreignId('pool_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_cents');
            $table->string('status', 16)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['pool_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        // Only the fields we act on are stored, never the full payload.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 255)->unique(); // idempotency is enforced here
            $table->string('type', 32);
            $table->string('contribution_reference', 64);
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('provider_created_at');
            $table->timestamp('processed_at')->nullable();
            $table->string('outcome', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('contributions');
    }
};
