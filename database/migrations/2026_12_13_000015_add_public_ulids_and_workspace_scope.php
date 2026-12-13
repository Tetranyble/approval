<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Upgrade of the pre-existing approval tables. Do not edit historical migrations:
 * installations with committed approval records must preserve numeric FKs,
 * request_id, immutable published JSON and workflow hashes.
 *
 * Run in a maintenance window with approval writes/schedulers stopped. On MySQL,
 * DDL may auto-commit; restore from backup if a migration step fails.
 */
return new class extends Migration
{
    private const TABLES = [
        'approval_workflows', 'approvals', 'approval_stages', 'approval_votes',
        'approval_assignments', 'approval_audits', 'approval_outbox', 'approval_commands',
        'approval_grants', 'approval_veto_reviews', 'approval_timeout_actions',
        'approval_exception_reviews', 'approval_assignment_slots',
    ];

    private const EXISTING_SCOPED = [
        'approval_workflows', 'approvals', 'approval_outbox', 'approval_commands',
        'approval_grants', 'approval_timeout_actions',
    ];

    public function up(): void
    {
        $connection = config('approval.persistence_connection');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);

        // Rename pre-existing tenant columns, keeping values and indexes intact.
        foreach (self::EXISTING_SCOPED as $table) {
            $schema->table($table, static function (Blueprint $t): void {
                $t->renameColumn('tenant_id', 'workspace_id');
            });
            $schema->table($table, static function (Blueprint $t): void {
                $t->string('workspace_id', 191)->change();
            });
        }

        // Every table gets a public ULID and a workspace scope.
        foreach (self::TABLES as $table) {
            $hasScope = in_array($table, self::EXISTING_SCOPED, true);
            $schema->table($table, static function (Blueprint $t) use ($hasScope): void {
                $t->ulid('uuid')->nullable();
                if (! $hasScope) {
                    $t->string('workspace_id', 191)->nullable();
                }
            });
        }

        // Fill scope of child records from the authoritative parent record.
        foreach (self::TABLES as $table) {
            if (in_array($table, self::EXISTING_SCOPED, true)) {
                continue;
            }
            $db->table($table)->orderBy('id')->chunkById(200, static function ($records) use ($db, $table): void {
                $ids = $records->pluck('approval_id')->unique()->values()->all();
                $workspaces = $db->table('approvals')->whereIn('id', $ids)->pluck('workspace_id', 'id');
                foreach ($records as $record) {
                    $workspaceId = $workspaces->get($record->approval_id);
                    if (! is_string($workspaceId) || $workspaceId === '') {
                        throw new RuntimeException("{$table} contains a row without a valid approval parent");
                    }
                    $db->table($table)->where('id', $record->id)->update(['workspace_id' => $workspaceId]);
                }
            });
        }

        // Generate ULIDs in batches, including every pre-existing child row.
        foreach (self::TABLES as $table) {
            $db->table($table)->orderBy('id')->chunkById(200, static function ($records) use ($db, $table): void {
                foreach ($records as $record) {
                    if ($record->uuid !== null) {
                        throw new RuntimeException("Unexpected pre-existing UUID in {$table}");
                    }
                    $db->table($table)->where('id', $record->id)
                        ->update(['uuid' => (string) Str::ulid()]);
                }
            });
        }

        foreach (self::TABLES as $table) {
            $schema->table($table, static function (Blueprint $t): void {
                $t->ulid('uuid')->nullable(false)->change();
                $t->string('workspace_id', 191)->nullable(false)->change();
                $t->unique('uuid');
                $t->index(['workspace_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(config('approval.persistence_connection'));
        foreach (array_reverse(self::TABLES) as $table) {
            $schema->table($table, static function (Blueprint $t): void {
                $t->dropIndex(['workspace_id', 'id']);
                $t->dropUnique(['uuid']);
                $t->dropColumn('uuid');
            });
            if (! in_array($table, self::EXISTING_SCOPED, true)) {
                $schema->table($table, static function (Blueprint $t): void {
                    $t->dropColumn('workspace_id');
                });
            }
        }
        foreach (self::EXISTING_SCOPED as $table) {
            $schema->table($table, static function (Blueprint $t): void {
                $t->string('workspace_id', 80)->change();
                $t->renameColumn('workspace_id', 'tenant_id');
            });
        }
    }
};
