<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('workflow_key', 80);
            $table->string('version_id', 100);
            $table->json('definition');
            $table->char('content_hash', 64);
            $table->dateTime('published_at', 6);
            $table->unique(['workspace_id', 'workflow_key', 'id'], 'approval_workflows_workspace_key_id_uq');
            $table->unique(['workspace_id', 'workflow_key', 'version_id'], 'approval_workflow_version_uq');
            $table->index(['workspace_id', 'workflow_key', 'published_at'], 'approval_workflow_current_ix');
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflows');
    }
};
