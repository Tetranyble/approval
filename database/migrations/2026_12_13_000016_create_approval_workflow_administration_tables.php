<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('approval.persistence_connection');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);

        $schema->create('approval_workflow_drafts', static function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->ulid('uuid')->unique();
            $t->string('workspace_id', 191);
            $t->string('workflow_key', 80);
            $t->string('version_id', 100);
            $t->json('definition');
            $t->char('content_hash', 64);
            $t->unsignedInteger('draft_revision')->default(1);
            $t->string('status', 16)->default('DRAFT');
            $t->unsignedBigInteger('published_workflow_id')->nullable();
            $t->string('created_by', 100);
            $t->string('updated_by', 100);
            $t->dateTime('created_at', 6);
            $t->dateTime('updated_at', 6);
            $t->unique(['workspace_id', 'workflow_key', 'version_id'], 'approval_draft_version_uq');
            $t->index(['workspace_id', 'workflow_key', 'status'], 'approval_draft_lookup_ix');
            $t->foreign('published_workflow_id')->references('id')->on('approval_workflows')->restrictOnDelete();
        });
        $schema->create('approval_workflow_heads', static function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->ulid('uuid')->unique();
            $t->string('workspace_id', 191);
            $t->string('workflow_key', 80);
            $t->unsignedBigInteger('active_workflow_id')->nullable();
            $t->dateTime('updated_at', 6);
            $t->unique(['workspace_id', 'workflow_key'], 'approval_head_workspace_key_uq');
            $t->foreign('active_workflow_id')->references('id')->on('approval_workflows')->restrictOnDelete();
        });
        $schema->create('approval_workflow_admin_events', static function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->ulid('uuid')->unique();
            $t->string('workspace_id', 191);
            $t->string('workflow_key', 80);
            $t->string('version_id', 100);
            $t->string('operation', 40);
            $t->string('actor_id', 100);
            $t->json('details');
            $t->dateTime('occurred_at', 6);
            $t->index(['workspace_id', 'workflow_key', 'occurred_at'], 'approval_admin_events_lookup_ix');
        });

        // Backfill current-published pointers without changing any immutable JSON.
        foreach ($db->table('approval_workflows')->orderBy('published_at')->orderBy('id')->get() as $published) {
            $row = $db->table('approval_workflow_heads')
                ->where('workspace_id', $published->workspace_id)
                ->where('workflow_key', $published->workflow_key)->first();
            if ($row === null) {
                $db->table('approval_workflow_heads')->insert([
                    'uuid' => (string) Str::ulid(), 'workspace_id' => $published->workspace_id,
                    'workflow_key' => $published->workflow_key,
                    'active_workflow_id' => $published->id,
                    'updated_at' => $published->published_at,
                ]);
            } else {
                $db->table('approval_workflow_heads')->where('id', $row->id)->update([
                    'active_workflow_id' => $published->id, 'updated_at' => $published->published_at,
                ]);
            }
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(config('approval.persistence_connection'));
        $schema->dropIfExists('approval_workflow_admin_events');
        $schema->dropIfExists('approval_workflow_heads');
        $schema->dropIfExists('approval_workflow_drafts');
    }
};
