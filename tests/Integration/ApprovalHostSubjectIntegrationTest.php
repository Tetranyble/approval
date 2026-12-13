<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalHostIntegrationServiceProvider;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalHostSubjectIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_host_trait_returns_guarded_public_summary_without_internal_keys(): void
    {
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
        $this->app->instance(ApprovalPermissionAuthorizer::class, new class implements ApprovalPermissionAuthorizer
        {
            public function allows(string $actorId, string $workspaceId, string $ability, array $context = []): bool
            {
                return $actorId === 'manager' && $workspaceId === 'w1'
                    && in_array($ability, ['approval.list', 'approval.view'], true);
            }
        });

        $approval = Approval::factory()->create([
            'workspace_id' => 'w1',
            'workflow_key' => 'LOAN',
            'subject_type' => 'loan',
            'subject_id' => '42',
            'status' => 'AUTHORIZED',
        ]);

        $loan = new class extends Model implements ApprovalSubject
        {
            use HasApprovals;

            public function approvalWorkflowKey(): string
            {
                return 'LOAN';
            }

            public function getMorphClass(): string
            {
                return 'loan';
            }
        };
        $loan->setRawAttributes(['id' => 42, 'workspace_id' => 'w1'], true);
        $loan->exists = true;

        $latest = $loan->latestApproval('manager');
        self::assertSame($approval->uuid, $latest['uuid']);
        self::assertSame('AUTHORIZED', $latest['status']);
        self::assertSame(
            ['uuid', 'status', 'workflow_key', 'workflow_version_id', 'last_changed_at'],
            array_keys($latest),
        );
        self::assertTrue($loan->isApprovalAuthorized('manager'));
        self::assertFalse($loan->hasPendingApproval('manager'));

        $this->expectException(AuthorizationException::class);
        $loan->latestApproval('untrusted-actor');
    }
}
