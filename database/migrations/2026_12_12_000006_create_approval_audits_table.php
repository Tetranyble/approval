<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_audits', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->unsignedBigInteger('event_sequence');
            $table->string('event_type', 80);
            $table->dateTime('occurred_at', 6);
            $table->json('payload');
            $table->unique(['approval_id', 'event_sequence'], 'approval_audits_sequence_uq');
            $table->foreign(['workspace_id', 'approval_id'], 'approval_audits_request_fk')->references(['workspace_id', 'id'])->on('approvals')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_audits');
    }
};
