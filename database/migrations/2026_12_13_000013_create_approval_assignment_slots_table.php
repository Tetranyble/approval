<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_assignment_slots', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->ulid('uuid')->unique();
            $table->string('workspace_id', 191);
            $table->unsignedBigInteger('approval_id');
            $table->string('stage_key', 80);
            $table->string('principal_id', 100);
            $table->unsignedInteger('weight');
            $table->unsignedInteger('ordinal');
            $table->unique(['approval_id', 'stage_key', 'principal_id'], 'approval_slot_principal_uq');
            $table->unique(['approval_id', 'stage_key', 'ordinal'], 'approval_slot_ordinal_uq');
            $table->index(['principal_id', 'id'], 'approval_slot_inbox_ix');
            $table->foreign(['workspace_id', 'approval_id', 'stage_key'], 'approval_slot_assignment_fk')
                ->references(['workspace_id', 'approval_id', 'stage_key'])
                ->on('approval_assignments')->restrictOnDelete();
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_assignment_slots');
    }
};
