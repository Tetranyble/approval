<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_managed_assignments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('workflow_key', 80);
            $table->string('stage_key', 80);
            $table->unsignedBigInteger('revision');
            $table->json('actors');
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'workflow_key', 'stage_key'], 'approval_managed_stage_uq');
            $table->foreign(['workspace_id', 'workflow_key'], 'approval_managed_workflow_fk')
                ->references(['workspace_id', 'workflow_key'])->on('approval_workflow_heads')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_managed_assignments');
    }
};
