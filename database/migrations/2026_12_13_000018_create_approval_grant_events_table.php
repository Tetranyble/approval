<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_grant_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->ulid('grant_uuid');
            $table->string('event_type', 24);
            $table->string('actor_id', 100);
            $table->string('reason_code', 80);
            $table->string('command_key', 128);
            $table->char('fingerprint', 64);
            $table->dateTime('occurred_at', 6);
            $table->unique(['workspace_id', 'command_key'], 'approval_grant_commands_unique');
            $table->index(['workspace_id', 'grant_uuid', 'id'], 'approval_grant_events_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_grant_events');
    }
};
