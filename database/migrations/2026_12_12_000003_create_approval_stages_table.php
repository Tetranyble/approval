<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_stages', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->string('stage_key', 80);
            $t->string('status', 32);
            $t->dateTime('activated_at', 6)->nullable();
            $t->dateTime('expiry_at', 6)->nullable();
            $t->unique(['approval_id', 'stage_key'], 'approval_stages_slot_uq');
            $t->index(['status', 'expiry_at'], 'approval_stages_deadline_ix');
            $t->foreign('approval_id', 'approval_stages_request_fk')->references('id')->on('approvals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_stages');
    }
};
