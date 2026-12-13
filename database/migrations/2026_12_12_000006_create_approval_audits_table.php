<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_audits', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->unsignedBigInteger('event_sequence');
            $t->string('event_type', 80);
            $t->dateTime('occurred_at', 6);
            $t->json('payload');
            $t->unique(['approval_id', 'event_sequence'], 'approval_audits_sequence_uq');
            $t->foreign('approval_id', 'approval_audits_request_fk')->references('id')->on('approvals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_audits');
    }
};
