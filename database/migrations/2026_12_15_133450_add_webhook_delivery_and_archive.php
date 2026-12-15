<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preserve the inbox key throughout archival and track independent HTTP deliveries.
     */
    public function up(): void
    {
        Schema::table('webhook_events', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->string('delivery_status', 16)->nullable();
            $table->unsignedInteger('delivery_generation')->default(0);
            $table->unsignedInteger('delivery_attempt')->default(0);
            $table->unsignedInteger('received_count')->default(0);
            $table->index(['account', 'archived_at', 'id']);
        });
        Schema::table('webhook_support_access', function (Blueprint $table): void {
            $table->boolean('can_redeliver')->default(false);
            $table->boolean('can_archive')->default(false);
        });
        Schema::create('webhook_http_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('webhook_event_id')->constrained();
            $table->uuid('attempt_id')->unique();
            $table->string('direction', 8);
            $table->string('method', 8);
            $table->string('address', 200);
            $table->unsignedInteger('generation');
            $table->unsignedInteger('attempt');
            $table->unsignedSmallInteger('status')->nullable();
            $table->string('error_code', 48)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('request_preview', 256);
            $table->string('response_preview', 128)->nullable();
            $table->timestamp('created_at');
            $table->index(['webhook_event_id', 'id']);
            $table->unique(['webhook_event_id', 'direction', 'generation', 'attempt'], 'webhook_http_attempt_key');
        });
        Schema::create('webhook_demo_receipts', function (Blueprint $table): void {
            $table->string('operation_key', 64)->primary();
            $table->string('fingerprint', 64);
            $table->timestamp('created_at');
        });
    }

    /**
     * Remove only the delivery and archive extension.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_demo_receipts');
        Schema::dropIfExists('webhook_http_log');
        Schema::table('webhook_support_access', function (Blueprint $table): void {
            $table->dropColumn(['can_redeliver', 'can_archive']);
        });
        Schema::table('webhook_events', function (Blueprint $table): void {
            $table->dropIndex(['account', 'archived_at', 'id']);
            $table->dropColumn(['archived_at', 'delivery_status', 'delivery_generation', 'delivery_attempt', 'received_count']);
        });
    }
};
