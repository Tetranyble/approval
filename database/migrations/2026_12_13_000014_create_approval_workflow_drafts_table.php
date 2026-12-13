<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflow_drafts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('workflow_key', 80);
            $table->string('version_id', 100);
            $table->json('definition');
            $table->char('content_hash', 64);
            $table->unsignedInteger('draft_revision')->default(1);
            $table->string('status', 16)->default('DRAFT');
            $table->unsignedBigInteger('published_workflow_id')->nullable();
            $table->string('created_by', 100);
            $table->string('updated_by', 100);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'workflow_key', 'version_id'], 'approval_draft_version_uq');
            $table->index(['workspace_id', 'workflow_key', 'status'], 'approval_draft_lookup_ix');
            $table->foreign(['workspace_id', 'workflow_key', 'published_workflow_id'], 'approval_draft_published_fk')
                ->references(['workspace_id', 'workflow_key', 'id'])->on('approval_workflows')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflow_drafts');
    }
};
