<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_exception_reviews', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->string('stage_key', 80);
            $t->string('handler_key', 80);
            $t->string('rule_key', 80);
            $t->unsignedInteger('rule_version');
            $t->string('automation_reason', 80);
            $t->char('facts_hash', 64);
            $t->string('status', 16)->default('PENDING');
            $t->dateTime('requested_at', 6);
            $t->string('review_id', 100)->nullable();
            $t->string('reviewer_id', 100)->nullable();
            $t->string('decision', 16)->nullable();
            $t->string('review_reason_code', 80)->nullable();
            $t->dateTime('reviewed_at', 6)->nullable();
            $t->dateTime('cancelled_at', 6)->nullable();
            $t->unique(['approval_id', 'stage_key'], 'approval_exception_stage_uq');
            $t->unique(['approval_id', 'review_id'], 'approval_exception_review_id_uq');
            $t->index(['status', 'requested_at'], 'approval_exception_pending_ix');
            $t->foreign(['approval_id', 'stage_key'], 'approval_exception_stage_fk')
                ->references(['approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_exception_reviews');
    }
};
