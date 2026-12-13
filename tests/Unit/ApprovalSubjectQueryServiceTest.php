<?php

namespace Tetranyble\Approval\Tests\Unit;

use Illuminate\Auth\Access\AuthorizationException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalSubjectLookup;
use Tetranyble\Approval\Application\Services\ApprovalSubjectQueryService;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

class ApprovalSubjectQueryServiceTest extends TestCase
{
    private function subject(string $workspace = 'w1'): ApprovalSubject
    {
        return new class($workspace) implements ApprovalSubject
        {
            public function __construct(private string $workspace) {}

            public function approvalWorkspaceId(): string
            {
                return $this->workspace;
            }

            public function approvalSubjectType(): string
            {
                return 'loan';
            }

            public function approvalSubjectId(): string
            {
                return '42';
            }

            public function approvalWorkflowKey(): string
            {
                return 'LOAN';
            }
        };
    }

    private function service(bool $allowList = true, bool $allowView = true, bool $wrongSubject = false): ApprovalSubjectQueryService
    {
        $lookup = new class implements ApprovalSubjectLookup
        {
            public int $called = 0;

            public function requestIds(string $workspaceId, string $subjectType, string $subjectId, ?string $workflowKey, int $limit): array
            {
                $this->called++;
                if ($workspaceId !== 'w1') {
                    throw new \LogicException('Unexpected workspace');
                }

                return array_slice(['internal-request-1'], 0, $limit);
            }
        };

        $queries = new class($wrongSubject) implements ApprovalQueries
        {
            public function __construct(private bool $wrongSubject) {}

            public function find(string $workspaceId, string $requestId, string $actorId): ?array
            {
                return [
                    'uuid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
                    'request_id' => $requestId,
                    'workspace_id' => $workspaceId,
                    'subject_type' => $this->wrongSubject ? 'purchase' : 'loan',
                    'subject_id' => '42',
                    'workflow_key' => 'LOAN',
                    'workflow_version_id' => 'v1',
                    'status' => 'AUTHORIZED',
                    'last_changed_at' => '2026-12-13T00:00:00Z',
                    'private_data' => 'must not leak',
                ];
            }

            public function search(string $workspaceId, string $actorId, ?string $status, ?string $before, int $limit): array
            {
                return [];
            }

            public function inbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
            {
                return [];
            }

            public function exceptionInbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
            {
                return [];
            }

            public function history(string $workspaceId, string $requestId, string $actorId, ?string $before, int $limit): ?array
            {
                return [];
            }
        };

        $access = new class($allowList, $allowView) implements ApprovalReadAccessGuard
        {
            public function __construct(private bool $list, private bool $view) {}

            public function assertCanList(string $workspaceId, string $actorId): void
            {
                if (! $this->list) {
                    throw new AuthorizationException;
                }
            }

            public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void
            {
                if (! $this->view) {
                    throw new AuthorizationException;
                }
            }

            public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void {}

            public function assertCanViewInbox(string $workspaceId, string $actorId): void {}

            public function canViewExceptionTask(ApprovalRequestIdentity $identity, string $stageKey, string $handlerKey, string $ruleKey, int $ruleVersion, string $actorId): bool
            {
                return false;
            }
        };

        // Query port is responsible for assertCanView in production. Wrap it here
        // to exercise that responsibility with the same contract.
        $secureQueries = new class($queries, $access) implements ApprovalQueries
        {
            public function __construct(private ApprovalQueries $inner, private ApprovalReadAccessGuard $guard) {}

            public function find(string $workspaceId, string $requestId, string $actorId): ?array
            {
                $v = $this->inner->find($workspaceId, $requestId, $actorId);
                if ($v !== null) {
                    $this->guard->assertCanView(new ApprovalRequestIdentity(
                        id: $v['request_id'], workspaceId: $v['workspace_id'], workflowKey: $v['workflow_key'],
                        workflowVersionId: $v['workflow_version_id'], subjectType: $v['subject_type'],
                        subjectId: $v['subject_id'], requesterId: 'requester', makerId: 'maker'
                    ), $actorId);
                }

                return $v;
            }

            public function search(string $workspaceId, string $actorId, ?string $status, ?string $before, int $limit): array
            {
                return [];
            }

            public function inbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
            {
                return [];
            }

            public function exceptionInbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
            {
                return [];
            }

            public function history(string $workspaceId, string $requestId, string $actorId, ?string $before, int $limit): ?array
            {
                return [];
            }
        };

        return new ApprovalSubjectQueryService($lookup, $secureQueries, $access);
    }

    public function test_returns_only_safe_fields_and_latest_status(): void
    {
        $service = $this->service();
        $latest = $service->latest($this->subject(), 'actor');
        self::assertSame(['uuid', 'status', 'workflow_key', 'workflow_version_id', 'last_changed_at'], array_keys($latest));
        self::assertSame('AUTHORIZED', $latest['status']);
        self::assertTrue($service->isAuthorized($this->subject(), 'actor'));
        self::assertFalse($service->hasPending($this->subject(), 'actor'));
    }

    public function test_denies_without_list_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service(allowList: false)->latest($this->subject(), 'actor');
    }

    public function test_denies_without_per_request_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service(allowView: false)->history($this->subject(), 'actor');
    }

    public function test_detects_foreign_subject_projection(): void
    {
        $this->expectException(\LogicException::class);
        $this->service(wrongSubject: true)->history($this->subject(), 'actor');
    }
}
