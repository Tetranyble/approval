<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->string('tenant_id', 80);
            $t->string('request_id', 100);
            $t->string('workflow_key', 80);
            $t->string('workflow_version_id', 100);
            $t->char('workflow_hash', 64);
            $t->string('subject_type', 80);
            $t->string('subject_id', 160);
            $t->string('requester_id', 100);
            $t->string('maker_id', 100);
            $t->string('status', 32);
            $t->json('routing_facts');
            $t->unsignedBigInteger('domain_revision');
            $t->unsignedBigInteger('storage_version');
            $t->dateTime('last_changed_at', 6);
            $t->timestamps(6);
            $t->unique(['tenant_id', 'request_id'], 'approvals_tenant_request_uq');
            $t->index(['tenant_id', 'status'], 'approvals_tenant_status_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
