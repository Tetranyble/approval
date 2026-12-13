<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_veto_reviews', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('review_id', 100);
            $table->string('reviewer_id', 100);
            $table->string('decision', 16);
            $table->dateTime('reviewed_at', 6);
            $table->string('reason_code', 80)->nullable();
            $table->unique(['approval_id', 'review_id'], 'approval_veto_review_id_uq');
            $table->unique(['approval_id', 'stage_key', 'reviewer_id'], 'approval_veto_reviewer_uq');
            $table->foreign(['workspace_id', 'approval_id', 'stage_key'], 'approval_veto_stage_fk')
                ->references(['workspace_id', 'approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
            $table->index(['approval_id', 'reviewed_at'], 'approval_veto_time_ix');
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_veto_reviews');
    }
};
