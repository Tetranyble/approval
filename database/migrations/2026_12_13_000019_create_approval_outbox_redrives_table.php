<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('approval.persistence_connection'));
        $schema->create('approval_outbox_redrives', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('outbox_id');
            $table->string('operator_id', 191);
            $table->string('reason', 1000);
            $table->unsignedInteger('previous_attempts');
            $table->dateTime('created_at', 6);
            $table->foreign('outbox_id')->references('id')->on('approval_outbox')->restrictOnDelete();
            $table->index(['workspace_id', 'outbox_id', 'id'], 'approval_outbox_redrives_scope_idx');
        });
        $schema->table('approval_outbox', static function (Blueprint $table): void {
            $table->index(['published_at', 'failed_at', 'available_at', 'locked_until', 'id'], 'approval_general_outbox_claim_idx');
            $table->index(['workspace_id', 'aggregate_id', 'id', 'published_at'], 'approval_general_outbox_order_idx');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('approval.persistence_connection'));
        $schema->table('approval_outbox', static function (Blueprint $table): void {
            $table->dropIndex('approval_general_outbox_claim_idx');
            $table->dropIndex('approval_general_outbox_order_idx');
        });
        $schema->dropIfExists('approval_outbox_redrives');
    }
};
