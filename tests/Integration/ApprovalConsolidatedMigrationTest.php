<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalConsolidatedMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'approval_workflows', 'approvals', 'approval_stages', 'approval_votes',
        'approval_assignments', 'approval_audits', 'approval_outbox', 'approval_commands',
        'approval_grants', 'approval_veto_reviews', 'approval_timeout_actions',
        'approval_exception_reviews', 'approval_assignment_slots', 'approval_workflow_drafts',
        'approval_workflow_heads', 'approval_workflow_admin_events', 'approval_delegation_locks',
        'approval_grant_events', 'approval_business_executions', 'approval_outbox_redrives',
        'approval_managed_assignments',
    ];

    public function test_all_tables_have_public_identifiers_and_workspace_scope_from_creation(): void
    {
        $schema = Schema::getFacadeRoot();

        foreach (self::TABLES as $table) {
            self::assertTrue($schema->hasTable($table), $table);
            $columns = array_column($schema->getColumns($table), null, 'name');
            self::assertArrayHasKey('id', $columns, $table);
            self::assertArrayHasKey('uuid', $columns, $table);
            self::assertArrayHasKey('workspace_id', $columns, $table);
            self::assertFalse($columns['uuid']['nullable'], $table);
            self::assertFalse($columns['workspace_id']['nullable'], $table);

            $uniqueIndexes = array_filter($schema->getIndexes($table), static fn (array $index): bool => $index['unique']);
            self::assertContains(['uuid'], array_column($uniqueIndexes, 'columns'), $table);
        }

        self::assertTrue($schema->hasColumns('approval_outbox', [
            'available_at', 'locked_until', 'lock_token', 'failed_at', 'delivery_outcome',
        ]));
        $outboxIndexes = array_column($schema->getIndexes('approval_outbox'), 'name');
        foreach (['approval_timeout_delivery_idx', 'approval_general_outbox_claim_idx', 'approval_general_outbox_order_idx'] as $index) {
            self::assertContains($index, $outboxIndexes);
        }
    }

    public function test_each_migration_creates_and_rolls_back_one_table_on_a_named_connection(): void
    {
        if (! in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('The isolated migration rollback test requires PDO SQLite.');
        }

        $connection = 'approval_migration_verification';
        $previousConnection = DB::getDefaultConnection();
        config([
            'database.connections.'.$connection => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge($connection);
        DB::setDefaultConnection($connection);

        try {
            $schema = Schema::getFacadeRoot();
            $files = glob(dirname(__DIR__, 2).'/database/migrations/*.php');
            sort($files);
            self::assertCount(count(self::TABLES), $files);
            $migrations = [];
            foreach ($files as $offset => $file) {
                $migration = require $file;
                self::assertNull($migration->getConnection());
                $migration->up();
                $migrations[] = $migration;
                self::assertTrue($schema->hasTable(self::TABLES[$offset]));
                self::assertCount($offset + 1, $schema->getTableListing());
            }

            foreach (array_reverse($migrations, true) as $offset => $migration) {
                $migration->down();
                self::assertFalse($schema->hasTable(self::TABLES[$offset]));
                self::assertCount($offset, $schema->getTableListing());
            }
        } finally {
            DB::purge($connection);
            DB::setDefaultConnection($previousConnection);
        }
    }
}
