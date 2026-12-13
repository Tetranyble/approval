<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_assignments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('workflow_version_id', 100);
            $table->string('scope_key', 120);
            $table->string('strategy', 32);
            $table->dateTime('resolved_at', 6);
            $table->boolean('business_ordered');
            $table->char('provenance_hash', 64);
            $table->json('slots');
            $table->json('position_actors')->nullable();
            $table->unique(['workspace_id', 'approval_id', 'stage_key'], 'approval_assignments_workspace_stage_uq');
            $table->unique(['approval_id', 'stage_key'], 'approval_assignments_stage_uq');
            $table->foreign(['workspace_id', 'approval_id', 'stage_key'], 'approval_assignments_stage_fk')->references(['workspace_id', 'approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_assignments');
    }
};
