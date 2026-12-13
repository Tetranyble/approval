<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_grants', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->string('grant_id', 100);
            $t->string('source', 32);
            $t->string('tenant_id', 80);
            $t->string('scope_key', 120);
            $t->string('workflow_key', 80);
            $t->string('stage_key', 80)->nullable();
            $t->string('principal_id', 100);
            $t->string('delegate_id', 100);
            $t->string('authorized_by', 100);
            $t->dateTime('valid_from', 6);
            $t->dateTime('valid_until', 6);
            $t->dateTime('revoked_at', 6)->nullable();
            $t->unique(['tenant_id', 'grant_id'], 'approval_grants_identity_uq');
            $t->index(['tenant_id', 'workflow_key', 'principal_id', 'delegate_id'], 'approval_grants_lookup_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_grants');
    }
};
