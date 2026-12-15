<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the inbox, audit trail, demo payment ledger and support permissions.
     */
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 32);
            $table->string('account', 64);
            $table->string('external_id', 80);
            $table->string('type', 40);
            $table->string('fingerprint', 64);
            $table->string('payment_reference', 80);
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3);
            $table->string('scenario', 24);
            $table->string('status', 16);
            $table->unsignedInteger('generation')->default(1);
            $table->string('last_error', 48)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'account', 'external_id'], 'webhook_events_source_key');
            $table->index(['account', 'status', 'id']);
            $table->index(['account', 'external_id']);
        });

        Schema::create('webhook_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('webhook_event_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            $table->string('outcome', 32);
            $table->unsignedInteger('generation')->nullable();
            $table->unsignedInteger('attempt')->nullable();
            $table->string('error_code', 48)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['webhook_event_id', 'id']);
        });

        Schema::create('webhook_demo_payments', function (Blueprint $table): void {
            $table->foreignId('webhook_event_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('payment_reference', 80);
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3);
            $table->timestamp('created_at');
        });

        Schema::create('webhook_support_access', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('account', 64);
            $table->boolean('can_retry')->default(false);
            $table->primary(['user_id', 'account']);
        });
    }

    /**
     * Remove the tables in dependency order.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_support_access');
        Schema::dropIfExists('webhook_demo_payments');
        Schema::dropIfExists('webhook_activity');
        Schema::dropIfExists('webhook_events');
    }
};
