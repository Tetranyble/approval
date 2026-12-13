<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_stages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('status', 32);
            $table->dateTime('activated_at', 6)->nullable();
            $table->dateTime('expiry_at', 6)->nullable();
            $table->unique(['workspace_id', 'approval_id', 'stage_key'], 'approval_stages_workspace_slot_uq');
            $table->unique(['approval_id', 'stage_key'], 'approval_stages_slot_uq');
            $table->index(['status', 'expiry_at'], 'approval_stages_deadline_ix');
            $table->foreign(['workspace_id', 'approval_id'], 'approval_stages_request_fk')->references(['workspace_id', 'id'])->on('approvals')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_stages');
    }
};
