<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes\ApprovalApiRoutes;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalDelegationHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('approval.http.delegation_administration_enabled', true);
        $this->app->bind(ApprovalClock::class, static fn () => new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')));
        $this->app->bind(ApprovalDelegationAdministrationGuard::class, static fn () => new class implements ApprovalDelegationAdministrationGuard
        {
            public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null, ?string $principalId = null, ?string $delegateId = null): void
            {
                if ($workspaceId !== 'workspace-1' || $actorId !== 'admin') {
                    throw new AuthorizationException('Delegation forbidden');
                }
            }
        });
        $this->app->bind(ApprovalHttpPrincipalResolver::class, static fn () => new class implements ApprovalHttpPrincipalResolver
        {
            public function resolve(Request $request): ApprovalHttpPrincipal
            {
                return new ApprovalHttpPrincipal('workspace-1', (string) $request->user()->getAuthIdentifier());
            }
        });
        ApprovalApiRoutes::register('api/approvals', ['auth']);
        $this->actingAs(new GenericUser(['id' => 'admin']));
    }

    public function test_create_list_show_revoke_and_hide_private_ids(): void
    {
        $response = $this->postJson('/api/approvals/delegations', [
            'scope_key' => 'branch:01', 'workflow_key' => 'LOAN', 'stage_key' => 'REVIEW',
            'principal_id' => 'approver-1', 'delegate_id' => 'delegate-1', 'source' => 'EXPLICIT',
            'valid_from' => '2026-12-13T13:00:00+00:00',
            'valid_until' => '2026-12-14T13:00:00+00:00',
            'reason_code' => 'ON_LEAVE',
        ], ['Idempotency-Key' => 'delegation:001']);
        $response->assertCreated();
        $uuid = $response->json('data.uuid');
        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $uuid);
        self::assertArrayNotHasKey('id', $response->json('data'));
        self::assertArrayNotHasKey('grant_id', $response->json('data'));
        $this->getJson('/api/approvals/delegations/'.$uuid)->assertOk();
        $this->getJson('/api/approvals/delegations?workflow_key=LOAN')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/approvals/delegations/'.$uuid.'/history')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/approvals/delegations/'.$uuid.'/revoke', [
            'reason_code' => 'RETURNED',
        ], ['Idempotency-Key' => 'delegation:revoke:001'])->assertOk();
    }

    public function test_management_guard_denies_user(): void
    {
        $this->actingAs(new GenericUser(['id' => 'viewer']));
        $this->getJson('/api/approvals/delegations')->assertForbidden();
    }
}
