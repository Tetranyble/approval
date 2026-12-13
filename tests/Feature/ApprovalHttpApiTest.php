<?php

namespace Tetranyble\Approval\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tetranyble\Approval\Application\Commands\CancelApproval;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RecordApprovalExceptionReview;
use Tetranyble\Approval\Application\Commands\RecordApprovalVeto;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Tests\Integration\ApplicationTestAccessGuard;
use Tetranyble\Approval\Tests\Integration\ApplicationTestRuntimeProvider;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalHttpApiTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('approval.http.enabled', true);
        $app['config']->set('approval.http.prefix', 'api/approvals');
        $app['config']->set('approval.http.middleware', ['auth']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(ApprovalAccessGuard::class, ApplicationTestAccessGuard::class);
        $this->app->bind(ApprovalRuntimeProvider::class, ApplicationTestRuntimeProvider::class);
        $this->app->instance(ApprovalHttpPrincipalResolver::class, new class implements ApprovalHttpPrincipalResolver
        {
            public function resolve(Request $request): ApprovalHttpPrincipal
            {
                return new ApprovalHttpPrincipal('workspace-a', (string) $request->user()->getAuthIdentifier());
            }
        });
        $this->app->instance(ApprovalReadAccessGuard::class, new class implements ApprovalReadAccessGuard
        {
            public function assertCanList(string $workspaceId, string $actorId): void {}

            public function assertCanView(ApprovalRequestIdentity $identity, string $actorId): void {}

            public function assertCanViewHistory(ApprovalRequestIdentity $identity, string $actorId): void {}

            public function assertCanViewInbox(string $workspaceId, string $actorId): void {}

            public function canViewExceptionTask(ApprovalRequestIdentity $identity, string $stageKey, string $handlerKey, string $ruleKey, int $ruleVersion, string $actorId): bool
            {
                return false;
            }
        });
    }

    public function test_client_cannot_supply_workspace_or_actor_and_authentication_is_required(): void
    {
        $this->getJson('/api/approvals')->assertUnauthorized();
        $this->actingAs(new GenericUser(['id' => 'alice']));
        $this->postJson('/api/approvals', [
            'workspace_id' => 'workspace-b', 'actor_id' => 'admin',
            'workflow_key' => 'LOAN', 'subject_type' => 'loan', 'subject_id' => 'loan-1',
        ], ['Idempotency-Key' => 'req-12345678'])->assertUnprocessable();
    }

    public function test_submit_command_uses_host_resolved_principal_and_header_idempotency_key(): void
    {
        $fake = new class implements ApprovalApplication
        {
            public ?SubmitApproval $last = null;

            public function submit(SubmitApproval $command): ApprovalOperationResult
            {
                $this->last = $command;

                return new ApprovalOperationResult('approval-123', ApprovalRequestStatus::IN_PROGRESS);
            }

            public function castDecision(CastApprovalDecision $command): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }

            public function cancel(CancelApproval $command): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }

            public function recordExceptionReview(RecordApprovalExceptionReview $command): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }

            public function recordVetoReview(RecordApprovalVeto $command): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }

            public function expireDue(string $workspaceId, string $requestId): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }
        };
        $this->app->instance(ApprovalApplication::class, $fake);
        $record = Approval::factory()->create(['workspace_id' => 'workspace-a', 'request_id' => 'approval-123']);
        $this->actingAs(new GenericUser(['id' => 'alice']));
        $this->postJson('/api/approvals', [
            'workflow_key' => 'LOAN', 'subject_type' => 'loan', 'subject_id' => 'loan-1',
        ], ['Idempotency-Key' => 'req-12345678'])
            ->assertCreated()->assertJsonPath('data.uuid', $record->uuid)
            ->assertJsonMissing(['request_id' => 'approval-123']);
        self::assertSame('workspace-a', $fake->last->workspaceId);
        self::assertSame('alice', $fake->last->actorId);
        self::assertSame('req-12345678', $fake->last->commandKey);
    }

    public function test_show_history_and_list_do_not_reveal_other_workspaces(): void
    {
        $owned = Approval::factory()->create(['workspace_id' => 'workspace-a']);
        $foreign = Approval::factory()->create(['workspace_id' => 'workspace-b']);
        $this->actingAs(new GenericUser(['id' => 'reader']));
        $this->getJson('/api/approvals')->assertOk()
            ->assertJsonCount(1, 'data.items');
        $this->getJson('/api/approvals/'.$foreign->uuid)->assertNotFound();
        $this->getJson('/api/approvals/'.$owned->uuid)->assertOk()
            ->assertJsonPath('data.uuid', $owned->uuid)
            ->assertJsonMissingPath('data.request_id');
        $this->getJson('/api/approvals/'.$owned->uuid.'/history')->assertOk();
    }

    public function test_all_write_routes_build_commands_with_authenticated_host_identity(): void
    {
        $fake = new class implements ApprovalApplication
        {
            public ?CastApprovalDecision $decision = null;

            public ?CancelApproval $cancellation = null;

            public ?RecordApprovalExceptionReview $review = null;

            public function submit(SubmitApproval $command): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }

            public function castDecision(CastApprovalDecision $command): ApprovalOperationResult
            {
                $this->decision = $command;

                return new ApprovalOperationResult($command->requestId, ApprovalRequestStatus::IN_PROGRESS, decisionRecorded: true);
            }

            public function cancel(CancelApproval $command): ApprovalOperationResult
            {
                $this->cancellation = $command;

                return new ApprovalOperationResult($command->requestId, ApprovalRequestStatus::CANCELLED);
            }

            public function recordExceptionReview(RecordApprovalExceptionReview $command): ApprovalOperationResult
            {
                $this->review = $command;

                return new ApprovalOperationResult($command->requestId, ApprovalRequestStatus::IN_PROGRESS);
            }

            public function recordVetoReview(RecordApprovalVeto $command): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }

            public function expireDue(string $workspaceId, string $requestId): ApprovalOperationResult
            {
                throw new \LogicException('Unexpected call');
            }
        };
        $this->app->instance(ApprovalApplication::class, $fake);
        $record = Approval::factory()->create(['workspace_id' => 'workspace-a', 'request_id' => 'request-12']);
        $this->actingAs(new GenericUser(['id' => 'authenticated-bob']));
        $this->postJson('/api/approvals/'.$record->uuid.'/decisions', [
            'stage_key' => 'MANAGER', 'principal_id' => 'alice', 'vote' => 'APPROVE',
        ], ['Idempotency-Key' => 'vote-1234567'])->assertOk()->assertJsonPath('data.decision_recorded', true);
        self::assertSame('workspace-a', $fake->decision->workspaceId);
        self::assertSame('authenticated-bob', $fake->decision->actorId);
        self::assertSame('alice', $fake->decision->principalId);

        $this->postJson('/api/approvals/'.$record->uuid.'/exception-reviews', [
            'stage_key' => 'RISK', 'decision' => 'DENY', 'reason_code' => 'MISSING_EVIDENCE',
        ], ['Idempotency-Key' => 'exception-12345'])->assertOk();
        self::assertSame('authenticated-bob', $fake->review->actorId);
        self::assertSame('DENY', $fake->review->decision->value);

        $this->postJson('/api/approvals/'.$record->uuid.'/cancel', [
            'reason_code' => 'REQUEST_WITHDRAWN',
        ], ['Idempotency-Key' => 'cancel-123456'])->assertOk();
        self::assertSame('authenticated-bob', $fake->cancellation->actorId);
        self::assertSame('workspace-a', $fake->cancellation->workspaceId);
    }

    public function test_idempotency_header_is_required(): void
    {
        $this->actingAs(new GenericUser(['id' => 'alice']));
        $this->postJson('/api/approvals', [
            'workflow_key' => 'LOAN', 'subject_type' => 'loan', 'subject_id' => 'loan-1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['command_key']);
    }

    public function test_inbox_request_has_a_bounded_page_size(): void
    {
        $this->actingAs(new GenericUser(['id' => 'alice']));
        $this->getJson('/api/approvals/inbox?limit=200')->assertUnprocessable();
        $this->getJson('/api/approvals/inbox?limit=10')->assertOk()->assertJsonPath('data.items', []);
    }
}
