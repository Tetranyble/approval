<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_outbox_redrives', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('outbox_id');
            $table->string('operator_id', 191);
            $table->string('reason', 1000);
            $table->unsignedInteger('previous_attempts');
            $table->dateTime('created_at', 6);
            $table->foreign(['workspace_id', 'outbox_id'], 'approval_redrive_outbox_fk')
                ->references(['workspace_id', 'id'])->on('approval_outbox')->restrictOnDelete();
            $table->index(['workspace_id', 'outbox_id', 'id'], 'approval_outbox_redrives_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_outbox_redrives');
    }
};
