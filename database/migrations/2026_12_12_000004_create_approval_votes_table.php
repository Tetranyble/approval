<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_votes', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->string('stage_key', 80);
            $t->string('decision_id', 100);
            $t->string('principal_id', 100);
            $t->string('actor_id', 100);
            $t->string('vote', 20);
            $t->dateTime('decided_at', 6);
            $t->string('delegation_evidence_id', 100)->nullable();
            $t->string('delegation_mode', 32)->nullable();
            $t->string('reason_code', 80)->nullable();
            $t->unique(['approval_id', 'decision_id'], 'approval_votes_decision_uq');
            $t->unique(['approval_id', 'stage_key', 'principal_id'], 'approval_votes_principal_uq');
            $t->unique(['approval_id', 'stage_key', 'actor_id'], 'approval_votes_actor_uq');
            $t->foreign(['approval_id', 'stage_key'], 'approval_votes_stage_fk')->references(['approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_votes');
    }
};
