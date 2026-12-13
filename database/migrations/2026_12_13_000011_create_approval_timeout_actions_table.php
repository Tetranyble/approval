<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_timeout_actions', static function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->string('tenant_id', 80);
            $t->string('stage_key', 80);
            $t->string('action_id', 80);
            $t->string('action_type', 16);
            $t->string('handler_key', 80)->nullable();
            $t->dateTime('due_at', 6);
            $t->string('status', 16)->default('PENDING'); // PENDING | ENQUEUED | EXECUTED | CANCELLED
            $t->dateTime('processed_at', 6)->nullable();
            $t->unique(['approval_id', 'stage_key', 'action_id'], 'approval_timeout_action_uq');
            $t->index(['status', 'due_at', 'id'], 'approval_timeout_due_idx');
            $t->foreign('approval_id', 'approval_timeout_approval_fk')
                ->references('id')->on('approvals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_timeout_actions');
    }
};
