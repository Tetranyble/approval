<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_votes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('decision_id', 100);
            $table->string('principal_id', 100);
            $table->string('actor_id', 100);
            $table->string('vote', 20);
            $table->dateTime('decided_at', 6);
            $table->string('retained_from_decision_id', 100)->nullable();
            $table->dateTime('original_decided_at', 6)->nullable();
            $table->boolean('automatic')->default(false);
            $table->string('delegation_evidence_id', 100)->nullable();
            $table->string('delegation_mode', 32)->nullable();
            $table->string('reason_code', 80)->nullable();
            $table->unique(['approval_id', 'decision_id'], 'approval_votes_decision_uq');
            $table->unique(['approval_id', 'stage_key', 'principal_id'], 'approval_votes_principal_uq');
            $table->unique(['approval_id', 'stage_key', 'actor_id'], 'approval_votes_actor_uq');
            $table->foreign(['workspace_id', 'approval_id', 'stage_key'], 'approval_votes_stage_fk')->references(['workspace_id', 'approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_votes');
    }
};
