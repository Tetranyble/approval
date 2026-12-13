<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_timeout_actions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('action_id', 80);
            $table->string('action_type', 16);
            $table->string('handler_key', 80)->nullable();
            $table->dateTime('due_at', 6);
            $table->string('status', 16)->default('PENDING'); // PENDING | ENQUEUED | EXECUTED | CANCELLED
            $table->dateTime('processed_at', 6)->nullable();
            $table->unique(['approval_id', 'stage_key', 'action_id'], 'approval_timeout_action_uq');
            $table->index(['status', 'due_at', 'id'], 'approval_timeout_due_idx');
            $table->foreign(['workspace_id', 'approval_id'], 'approval_timeout_approval_fk')
                ->references(['workspace_id', 'id'])->on('approvals')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_timeout_actions');
    }
};
