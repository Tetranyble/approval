<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_assignments', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('approval_id');
            $t->string('stage_key', 80);
            $t->string('workflow_version_id', 100);
            $t->string('scope_key', 120);
            $t->string('strategy', 32);
            $t->dateTime('resolved_at', 6);
            $t->boolean('business_ordered');
            $t->char('provenance_hash', 64);
            $t->json('slots');
            $t->unique(['approval_id', 'stage_key'], 'approval_assignments_stage_uq');
            $t->foreign(['approval_id', 'stage_key'], 'approval_assignments_stage_fk')->references(['approval_id', 'stage_key'])->on('approval_stages')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_assignments');
    }
};
