<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflow_heads', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('workflow_key', 80);
            $table->unsignedBigInteger('active_workflow_id')->nullable();
            $table->dateTime('updated_at', 6);
            $table->unique(['workspace_id', 'workflow_key'], 'approval_head_workspace_key_uq');
            $table->foreign(['workspace_id', 'workflow_key', 'active_workflow_id'], 'approval_head_active_fk')
                ->references(['workspace_id', 'workflow_key', 'id'])->on('approval_workflows')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflow_heads');
    }
};
