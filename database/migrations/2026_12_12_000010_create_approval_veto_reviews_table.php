<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_veto_reviews', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->string('stage_key', 80);
            $t->string('review_id', 100);
            $t->string('reviewer_id', 100);
            $t->string('decision', 16);
            $t->dateTime('reviewed_at', 6);
            $t->string('reason_code', 80)->nullable();
            $t->unique(['approval_id', 'review_id'], 'approval_veto_review_id_uq');
            $t->unique(['approval_id', 'stage_key', 'reviewer_id'], 'approval_veto_reviewer_uq');
            $t->foreign(['approval_id', 'stage_key'], 'approval_veto_stage_fk')
                ->references(['approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
            $t->index(['approval_id', 'reviewed_at'], 'approval_veto_time_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_veto_reviews');
    }
};
