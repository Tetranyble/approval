<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->string('tenant_id', 80);
            $t->string('workflow_key', 80);
            $t->string('version_id', 100);
            $t->json('definition');
            $t->char('content_hash', 64);
            $t->dateTime('published_at', 6);
            $t->unique(['tenant_id', 'workflow_key', 'version_id'], 'approval_workflow_version_uq');
            $t->index(['tenant_id', 'workflow_key', 'published_at'], 'approval_workflow_current_ix');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflows');
    }
};
