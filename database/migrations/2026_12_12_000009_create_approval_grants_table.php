<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_grants', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('grant_id', 100);
            $table->string('source', 32);
            $table->string('scope_key', 120);
            $table->string('workflow_key', 80);
            $table->string('stage_key', 80)->nullable();
            $table->string('principal_id', 100);
            $table->string('delegate_id', 100);
            $table->string('authorized_by', 100);
            $table->dateTime('valid_from', 6);
            $table->dateTime('valid_until', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->unique(['workspace_id', 'grant_id'], 'approval_grants_identity_uq');
            $table->index(['workspace_id', 'workflow_key', 'principal_id', 'delegate_id'], 'approval_grants_lookup_ix');
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_grants');
    }
};
