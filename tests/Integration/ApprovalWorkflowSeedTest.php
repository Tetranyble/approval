<?php

namespace Tetranyble\Approval\Tests\Integration;

use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowSeeder;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\PublishedWorkflowRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowAdministrationRepository;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalWorkflowSeedTest extends TestCase
{
    use RefreshDatabase;

    private function definition(string $key, string $version = 'v1', string $person = 'alice'): array
    {
        return [
            'workflow_key' => $key,
            'version_id' => $version,
            'stages' => [[
                'key' => 'REVIEW', 'depends_on' => [],
                'authorization' => ['mode' => 'MANUAL'],
                'decision' => ['type' => 'ALL'],
                'assignment' => ['strategy' => 'USER', 'user_ids' => [$person]],
                'coordination' => 'PARALLEL',
                'rejection' => [['type' => 'ANY_REJECT']],
                'timeout' => [], 'delegation' => 'DISABLED', 'sod' => [],
            ]],
        ];
    }

    private function seedCatalog(array $workspaces, bool $sync = false): array
    {
        return $this->app->make(ApprovalWorkflowSeeder::class)->seed($workspaces, 'deployment', $sync);
    }

    private function workflows(): PublishedWorkflowRepository
    {
        return $this->app->make(PublishedWorkflowRepository::class);
    }

    public function test_additive_seed_publishes_missing_versions_without_detaching_omitted_workflows(): void
    {
        $this->assertSame(2, $this->seedCatalog(['w1' => [$this->definition('LOAN'), $this->definition('CHANGE')]])['published']);
        $this->assertSame(1, $this->seedCatalog(['w1' => [$this->definition('LOAN')]])['unchanged']);
        $this->assertNotNull($this->workflows()->currentPublished('w1', 'CHANGE'));
        $this->assertDatabaseCount('approval_workflows', 2);
        $this->assertDatabaseCount('approval_workflow_admin_events', 2);
    }

    public function test_sync_detaches_only_catalog_managed_active_workflows_in_explicit_workspaces(): void
    {
        $this->seedCatalog(['w1' => [$this->definition('LOAN'), $this->definition('CHANGE')], 'w2' => [$this->definition('LOAN')]]);
        $this->publishManual('w1', 'MANUAL');
        $this->assertSame(1, $this->seedCatalog(['w1' => [$this->definition('LOAN')]], true)['detached']);
        $this->assertNull($this->workflows()->currentPublished('w1', 'CHANGE'));
        $this->assertNotNull($this->workflows()->findPublished('w1', 'CHANGE', 'v1'));
        $this->assertNotNull($this->workflows()->currentPublished('w1', 'MANUAL'));
        $this->assertNotNull($this->workflows()->currentPublished('w2', 'LOAN'));
        $this->assertSame(0, $this->seedCatalog(['w1' => [$this->definition('LOAN')]], true)['detached']);
        $this->assertSame(1, $this->seedCatalog(['w1' => []], true)['detached']);
        $this->assertDatabaseCount('approval_workflows', 4);
    }

    public function test_new_versions_preserve_history_and_only_sync_reactivates_existing_inactive_version(): void
    {
        $this->seedCatalog(['w1' => [$this->definition('LOAN')]]);
        $this->seedCatalog(['w1' => [$this->definition('LOAN', 'v2', 'bob')]]);
        $this->assertSame('v2', $this->workflows()->currentPublished('w1', 'LOAN')->definition->versionId);
        $this->assertSame(1, $this->seedCatalog(['w1' => [$this->definition('LOAN')]])['retained']);
        $this->assertSame('v2', $this->workflows()->currentPublished('w1', 'LOAN')->definition->versionId);
        $this->assertSame(1, $this->seedCatalog(['w1' => [$this->definition('LOAN')]], true)['activated']);
        $this->assertSame('v1', $this->workflows()->currentPublished('w1', 'LOAN')->definition->versionId);
        $this->assertNotNull($this->workflows()->findPublished('w1', 'LOAN', 'v2'));
        $this->assertDatabaseCount('approval_workflows', 2);
    }

    public function test_conflicting_version_rolls_back_whole_catalog(): void
    {
        $this->seedCatalog(['w1' => [$this->definition('LOAN')]]);
        try {
            $this->seedCatalog(['w1' => [$this->definition('ADD_FIRST'), $this->definition('LOAN', 'v1', 'bob')]], true);
            self::fail('Expected immutable version conflict');
        } catch (DomainException) {
            $this->assertNull($this->workflows()->currentPublished('w1', 'ADD_FIRST'));
            $this->assertDatabaseCount('approval_workflows', 1);
            $this->assertDatabaseCount('approval_workflow_admin_events', 1);
        }
    }

    public function test_duplicate_catalog_definition_is_rejected_before_writes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->seedCatalog(['w1' => [$this->definition('LOAN'), $this->definition('LOAN', 'v2')]]);
    }

    public function test_console_seed_is_opt_in_and_supports_workspace_scope(): void
    {
        config(['approval.catalog.enabled' => false]);
        $this->artisan('approval:seed')->assertExitCode(1);
        config([
            'approval.catalog.enabled' => true,
            'approval.catalog.workspaces' => ['w1' => [$this->definition('LOAN')], 'w2' => [$this->definition('LOAN')]],
        ]);
        $this->artisan('approval:seed', ['--workspace' => 'w1'])->assertExitCode(0);
        $this->assertNotNull($this->workflows()->currentPublished('w1', 'LOAN'));
        $this->assertNull($this->workflows()->currentPublished('w2', 'LOAN'));
        $this->artisan('approval:seed', ['--sync' => true, '--workspace' => 'unknown'])->assertExitCode(1);
        config(['approval.catalog.workspaces' => []]);
        $this->artisan('approval:seed', ['--sync' => true])->assertExitCode(0);
        $this->assertNotNull($this->workflows()->currentPublished('w1', 'LOAN'));
        config(['approval.catalog.workspaces' => ['w1' => []]]);
        $this->artisan('approval:seed', ['--sync' => true])->assertExitCode(0);
        $this->assertNull($this->workflows()->currentPublished('w1', 'LOAN'));
    }

    public function test_manual_successor_is_not_detached_when_catalog_key_is_removed(): void
    {
        $this->seedCatalog(['w1' => [$this->definition('LOAN')]]);
        $this->publishManual('w1', 'LOAN', 'v2');
        $this->assertSame(0, $this->seedCatalog(['w1' => []], true)['detached']);
        $this->assertSame('v2', $this->workflows()->currentPublished('w1', 'LOAN')->definition->versionId);
    }

    public function test_existing_draft_is_not_overwritten_by_catalog(): void
    {
        $repo = $this->app->make(WorkflowAdministrationRepository::class);
        $this->app->make(ApprovalTransactionManager::class)->transaction(fn () => $repo->createDraft(
            WorkflowDefinition::fromArray(['workspace_id' => 'w1', ...$this->definition('LOAN')]),
            'admin', new \DateTimeImmutable('2026-12-13T12:00:00Z'),
        ));
        try {
            $this->seedCatalog(['w1' => [$this->definition('LOAN')]]);
            self::fail('Expected existing draft conflict');
        } catch (DomainException) {
            $this->assertDatabaseCount('approval_workflows', 0);
            $this->assertDatabaseCount('approval_workflow_drafts', 1);
        }
    }

    private function publishManual(string $workspace, string $key, string $version = 'v1'): void
    {
        $repo = $this->app->make(WorkflowAdministrationRepository::class);
        $this->app->make(ApprovalTransactionManager::class)->transaction(function () use ($repo, $workspace, $key, $version): void {
            $at = new \DateTimeImmutable('2026-12-13T12:00:00Z');
            $draft = $repo->createDraft(WorkflowDefinition::fromArray(['workspace_id' => $workspace, ...$this->definition($key, $version)]), 'admin', $at);
            $repo->publishDraft($workspace, $draft->uuid, $draft->revision, 'admin', $at);
        });
    }
}
