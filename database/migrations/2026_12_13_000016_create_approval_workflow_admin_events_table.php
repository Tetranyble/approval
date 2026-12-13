<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflow_admin_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('workflow_key', 80);
            $table->string('version_id', 100);
            $table->string('operation', 40);
            $table->string('actor_id', 100);
            $table->json('details');
            $table->dateTime('occurred_at', 6);
            $table->index(['workspace_id', 'workflow_key', 'occurred_at'], 'approval_admin_events_lookup_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflow_admin_events');
    }
};
