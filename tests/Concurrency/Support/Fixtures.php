<?php

namespace Tetranyble\Approval\Tests\Concurrency\Support;

use DateTimeImmutable;
use DomainException;
use Illuminate\Contracts\Foundation\Application;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Tests\Integration\ApplicationTestAccessGuard;
use Tetranyble\Approval\Tests\Integration\ApplicationTestClock;
use Tetranyble\Approval\Tests\Integration\ApplicationTestRuntimeProvider;

final class Fixtures
{
    public const WORKSPACE = 'workspace-race';

    public const TIME = '2026-12-13T12:00:00Z';

    public static function bind(Application $app, string $time = self::TIME): void
    {
        $app->instance(ApprovalClock::class, new ApplicationTestClock(new DateTimeImmutable($time)));
        $app->instance(ApprovalRuntimeProvider::class, new ApplicationTestRuntimeProvider);
        $app->instance(ApprovalAccessGuard::class, new ApplicationTestAccessGuard);
        $app->instance(WorkflowAdministrationGuard::class, new class implements WorkflowAdministrationGuard
        {
            public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null): void
            {
                Fixtures::assertAdministrator($workspaceId, $actorId);
            }
        });
        $app->instance(ApprovalDelegationAdministrationGuard::class, new class implements ApprovalDelegationAdministrationGuard
        {
            public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null, ?string $principalId = null, ?string $delegateId = null): void
            {
                Fixtures::assertAdministrator($workspaceId, $actorId);
            }
        });
    }

    public static function assertAdministrator(string $workspaceId, string $actorId): void
    {
        if ($workspaceId !== self::WORKSPACE || $actorId !== 'admin') {
            throw new DomainException('Test administrator permission denied');
        }
    }

    public static function stages(bool $all = true, bool $expires = false): array
    {
        return [[
            'key' => 'REVIEW',
            'depends_on' => [],
            'authorization' => ['mode' => 'MANUAL'],
            'decision' => ['type' => $all ? 'ALL' : 'ANY_ONE'],
            'assignment' => ['strategy' => 'USER', 'user_ids' => ['alice', 'bob']],
            'coordination' => 'PARALLEL',
            'rejection' => [['type' => 'ANY_REJECT']],
            'timeout' => $expires ? [['id' => 'deadline', 'type' => 'EXPIRE', 'after_seconds' => 60]] : [],
            'delegation' => 'DISABLED',
            'sod' => [['type' => 'NO_SELF_APPROVAL']],
        ]];
    }
}
