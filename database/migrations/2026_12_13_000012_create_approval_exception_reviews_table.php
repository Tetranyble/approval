<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_exception_reviews', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('handler_key', 80);
            $table->string('rule_key', 80);
            $table->unsignedInteger('rule_version');
            $table->string('automation_reason', 80);
            $table->char('facts_hash', 64);
            $table->string('status', 16)->default('PENDING');
            $table->dateTime('requested_at', 6);
            $table->string('review_id', 100)->nullable();
            $table->string('reviewer_id', 100)->nullable();
            $table->string('decision', 16)->nullable();
            $table->string('review_reason_code', 80)->nullable();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->unique(['approval_id', 'stage_key'], 'approval_exception_stage_uq');
            $table->unique(['approval_id', 'review_id'], 'approval_exception_review_id_uq');
            $table->index(['status', 'requested_at'], 'approval_exception_pending_ix');
            $table->foreign(['workspace_id', 'approval_id', 'stage_key'], 'approval_exception_stage_fk')
                ->references(['workspace_id', 'approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_exception_reviews');
    }
};
