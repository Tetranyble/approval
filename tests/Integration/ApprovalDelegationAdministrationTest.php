<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\Commands\RevokeApprovalDelegation;
use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;
use Tetranyble\Approval\Application\Services\ApprovalDelegationAdministrationService;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAdministrationRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAuthorityRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalDelegationAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private ApprovalDelegationAdministrationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ApprovalDelegationAdministrationService(
            new EloquentDelegationAdministrationRepository,
            new LaravelApprovalTransactionManager,
            new class implements ApprovalDelegationAdministrationGuard
            {
                public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null, ?string $principalId = null, ?string $delegateId = null): void
                {
                    if ($workspaceId !== 'workspace-1' || $actorId !== 'admin') {
                        throw new AuthorizationException('Delegation management denied');
                    }
                }
            },
            new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')),
        );
    }

    private function command(string $key = 'delegation:create:001', ?string $stage = 'REVIEW'): GrantApprovalDelegation
    {
        return new GrantApprovalDelegation(
            'workspace-1', 'admin', 'branch:01', 'LOAN', $stage,
            'approver-1', 'delegate-1', DelegationMode::EXPLICIT,
            new DateTimeImmutable('2026-12-13T13:00:00Z'),
            new DateTimeImmutable('2026-12-14T13:00:00Z'), $key, 'ON_LEAVE',
        );
    }

    public function test_grant_is_audited_idempotent_and_revocable(): void
    {
        $grant = $this->service->grant($this->command());
        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $grant->uuid);
        self::assertSame($grant->uuid, $this->service->grant($this->command())->uuid);
        self::assertSame(1, DB::table('approval_grant_events')->count());
        self::assertCount(1, (new EloquentDelegationAuthorityRepository)->findForAction(
            'workspace-1', 'branch:01', 'LOAN', 'REVIEW', 'approver-1', 'delegate-1', new DateTimeImmutable('2026-12-13T14:00:00Z'),
        ));
        $revoked = $this->service->revoke(new RevokeApprovalDelegation('workspace-1', 'admin', $grant->uuid, 'delegation:revoke:001', 'RETURNED'));
        self::assertNotNull($revoked->revokedAt);
        self::assertSame(2, DB::table('approval_grant_events')->count());
        self::assertSame(['REVOKED', 'GRANTED'], array_map(static fn ($event) => $event->eventType, $this->service->history('workspace-1', 'admin', $grant->uuid)));
        self::assertSame($revoked->uuid, $this->service->revoke(new RevokeApprovalDelegation('workspace-1', 'admin', $grant->uuid, 'delegation:revoke:001', 'RETURNED'))->uuid);
        self::assertSame([], (new EloquentDelegationAuthorityRepository)->findForAction(
            'workspace-1', 'branch:01', 'LOAN', 'REVIEW', 'approver-1', 'delegate-1', new DateTimeImmutable('2026-12-13T14:00:00Z'),
        ));
    }

    public function test_overlap_is_rejected_without_creating_another_grant(): void
    {
        $this->service->grant($this->command());
        $this->expectException(DomainException::class);
        $this->service->grant($this->command('delegation:create:002'));
    }

    public function test_scope_and_actor_security_and_replay_fingerprint(): void
    {
        $grant = $this->service->grant($this->command());
        self::assertNull($this->service->find('workspace-1', 'admin', (string) str()->ulid()));
        self::assertCount(1, $this->service->list('workspace-1', 'admin', 'LOAN'));
        self::assertCount(0, (new EloquentDelegationAdministrationRepository)->list('workspace-2', null, 10));
        $this->expectException(DomainException::class);
        $this->service->grant($this->command('delegation:create:001', null));
    }
}
