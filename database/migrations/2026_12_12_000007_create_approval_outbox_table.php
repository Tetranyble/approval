<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_outbox', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->string('message_id', 100);
            $t->string('tenant_id', 80);
            $t->string('aggregate_id', 100);
            $t->string('event_type', 80);
            $t->string('idempotency_key', 200);
            $t->json('payload');
            $t->dateTime('occurred_at', 6);
            $t->dateTime('published_at', 6)->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->unique(['tenant_id', 'message_id'], 'approval_outbox_message_uq');
            $t->unique(['tenant_id', 'idempotency_key'], 'approval_outbox_idempotency_uq');
            $t->index(['published_at', 'id'], 'approval_outbox_pending_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_outbox');
    }
};
