<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('approval.persistence_connection'))
            ->create('approval_business_executions', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->ulid('uuid')->unique();
                $table->string('workspace_id', 191);
                $table->string('request_id', 100);
                $table->unsignedBigInteger('outbox_message_id')->unique();
                $table->string('idempotency_key', 200);
                $table->string('status', 16)->default('PENDING');
                $table->unsignedInteger('attempts')->default(0);
                $table->dateTime('available_at', 6);
                $table->dateTime('locked_until', 6)->nullable();
                $table->string('lock_token', 64)->nullable();
                $table->dateTime('succeeded_at', 6)->nullable();
                $table->dateTime('failed_at', 6)->nullable();
                $table->text('last_error')->nullable();
                $table->unique(['workspace_id', 'request_id'], 'approval_business_request_uq');
                $table->unique(['workspace_id', 'idempotency_key'], 'approval_business_command_uq');
                $table->index(['status', 'available_at', 'locked_until'], 'approval_business_due_ix');
                $table->foreign('outbox_message_id')->references('id')->on('approval_outbox')->restrictOnDelete();
            });
    }

    public function down(): void
    {
        Schema::connection(config('approval.persistence_connection'))->dropIfExists('approval_business_executions');
    }
};
