<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_outbox', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('message_id', 100);
            $table->string('aggregate_id', 100);
            $table->string('event_type', 80);
            $table->string('idempotency_key', 200);
            $table->json('payload');
            $table->dateTime('occurred_at', 6);
            $table->dateTime('published_at', 6)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->dateTime('available_at', 6)->nullable();
            $table->dateTime('locked_until', 6)->nullable();
            $table->string('lock_token', 64)->nullable();
            $table->dateTime('failed_at', 6)->nullable();
            $table->string('delivery_outcome', 16)->nullable(); // SENT | SKIPPED
            $table->unique(['workspace_id', 'id'], 'approval_outbox_workspace_id_uq');
            $table->unique(['workspace_id', 'message_id'], 'approval_outbox_message_uq');
            $table->unique(['workspace_id', 'idempotency_key'], 'approval_outbox_idempotency_uq');
            $table->index(['published_at', 'id'], 'approval_outbox_pending_ix');
            $table->index(['event_type', 'published_at', 'failed_at', 'available_at'], 'approval_timeout_delivery_idx');
            $table->index(['published_at', 'failed_at', 'available_at', 'locked_until', 'id'], 'approval_general_outbox_claim_idx');
            $table->index(['workspace_id', 'aggregate_id', 'id', 'published_at'], 'approval_general_outbox_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_outbox');
    }
};
