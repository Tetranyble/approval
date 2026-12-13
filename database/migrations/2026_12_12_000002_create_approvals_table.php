<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->string('request_id', 100);
            $table->string('predecessor_request_id', 100)->nullable();
            $table->char('signature_fingerprint', 64)->nullable();
            $table->string('workflow_key', 80);
            $table->string('workflow_version_id', 100);
            $table->char('workflow_hash', 64);
            $table->string('subject_type', 80);
            $table->string('subject_id', 160);
            $table->string('requester_id', 100);
            $table->string('maker_id', 100);
            $table->string('status', 32);
            $table->json('routing_facts');
            $table->unsignedBigInteger('domain_revision');
            $table->unsignedBigInteger('storage_version');
            $table->dateTime('last_changed_at', 6);
            $table->timestamps(6);
            $table->unique(['workspace_id', 'id'], 'approvals_workspace_id_uq');
            $table->unique(['workspace_id', 'request_id'], 'approvals_workspace_request_uq');
            $table->unique(['workspace_id', 'predecessor_request_id'], 'approvals_predecessor_uq');
            $table->foreign(['workspace_id', 'predecessor_request_id'], 'approvals_predecessor_fk')
                ->references(['workspace_id', 'request_id'])->on('approvals')->restrictOnDelete();
            $table->index(['workspace_id', 'status'], 'approvals_workspace_status_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
    }
};
