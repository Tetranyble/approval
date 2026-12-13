<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Port\In\ApprovalAssignmentAdministration;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowSeeder;
use Tetranyble\Approval\Application\Port\Out\ApprovalActorDirectory;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;
use Tetranyble\Approval\Application\Services\AbstractSubjectApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalHostIntegrationServiceProvider;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalSubjectFluentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // This fixture creates its host table inside the test transaction; SQLite
        // supports transactional DDL. Existing cross-driver engine tests remain separate.
        if (DB::connection()->getDriverName() !== 'sqlite') {
            self::markTestSkipped('Host fixture requires transactional SQLite DDL.');
        }
        Schema::create('fluent_subjects', function (Blueprint $table): void {
            $table->string('id');
            $table->string('workspace_id');
            $table->primary(['id', 'workspace_id']);
            $table->string('workflow');
            $table->string('unit_head_id');
            $table->string('maker_id');
            $table->string('amount');
            $table->string('currency');
        });
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
        $this->app->instance(ApprovalClock::class, new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')));
        $this->app->instance(ApprovalHttpWorkspaceResolver::class, new class implements ApprovalHttpWorkspaceResolver
        {
            public function resolve(Request $request, Authenticatable $actor): string
            {
                return 'airvend';
            }
        });
        $this->app->instance(ApprovalPermissionAuthorizer::class, new class implements ApprovalPermissionAuthorizer
        {
            public function allows(string $actorId, string $workspaceId, string $ability, array $context = []): bool
            {
                if (! in_array($workspaceId, ['airvend', 'other-tenant'], true)) {
                    return false;
                }

                return match ($ability) {
                    'approval.submit' => in_array($actorId, ['requester', 'other-requester'], true),
                    'approval.vote' => in_array($actorId, ['42', '0042', 'EMP/CEO', 'requester', 'CTO', 'SPONSOR'], true),
                    'approval.list', 'approval.view' => in_array($actorId, ['requester', 'other-requester', '42', '0042', 'EMP/CEO', 'CTO', 'SPONSOR'], true),
                    'approval.workflow.manage' => $actorId === 'admin',
                    default => false,
                };
            }
        });
        $this->app->instance(ApprovalActorDirectory::class, new class implements ApprovalActorDirectory
        {
            public function assertAssignable(string $workspaceId, string $actorId): void
            {
                if (! in_array($workspaceId, ['airvend', 'other-tenant'], true) || ! in_array($actorId, ['42', '0042', 'EMP/CEO', 'requester', 'CTO', 'SPONSOR'], true)) {
                    throw new DomainException('Unavailable actor');
                }
            }
        });
        $this->app->instance(ApprovalRuntimeProvider::class, new class extends AbstractSubjectApprovalRuntimeProvider
        {
            protected function loadSubject(string $workspaceId, string $subjectType, string $subjectId): ?ApprovalSubject
            {
                return match ($subjectType) {
                    'REQUISITION' => FluentSubjectFixture::query()->where('workspace_id', $workspaceId)->find($subjectId),
                    'CHANGE_REQUEST' => FluentChangeSubjectFixture::query()->where('workspace_id', $workspaceId)->find($subjectId),
                    default => null,
                };
            }

            protected function buildSubmission(ApprovalSubject $subject, SubmitApproval $command, DateTimeImmutable $at): SubmissionData
            {
                return new SubmissionData($subject->maker_id, new RoutingFacts([]));
            }

            protected function buildStage(ApprovalSubject $subject, ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
            {
                return new StageData('branch:ikeja', new DirectorySnapshot($identity->workspaceId, [
                    new Person('42', $identity->workspaceId, true),
                    new Person('0042', $identity->workspaceId, true),
                    new Person('EMP/CEO', $identity->workspaceId, true),
                    new Person('requester', $identity->workspaceId, true),
                    new Person('CTO', $identity->workspaceId, true),
                    new Person('SPONSOR', $identity->workspaceId, true),
                ]), new AutomationFacts([]));
            }
        });
        $definitions = require dirname(__DIR__, 2).'/examples/configured-workflows.php';
        $this->app->make(ApprovalWorkflowSeeder::class)->seed(['airvend' => $definitions], 'deployment');
        $reference = DB::table('approval_workflows')->where('workflow_key', 'PAYMENT_REQUISITION')->value('uuid');
        $this->app->make(ApprovalAssignmentAdministration::class)->sync('airvend', 'admin', $reference, 'SIGN_OFF', [
            ['position_key' => 'INTERNAL_CONTROL_AUDIT', 'actor_id' => '0042'],
            ['position_key' => 'MD_CEO', 'actor_id' => 'EMP/CEO'],
        ], 0);
    }

    private function subject(string $id = 'voucher/001', string $workspace = 'airvend'): FluentSubjectFixture
    {
        return FluentSubjectFixture::query()->create([
            'id' => $id, 'workspace_id' => $workspace, 'workflow' => 'PAYMENT_REQUISITION',
            'unit_head_id' => '42', 'maker_id' => 'requester', 'amount' => '500000.00', 'currency' => 'NGN',
        ]);
    }

    private function actor(string|int $id): FluentActorFixture
    {
        $actor = new FluentActorFixture(['id' => $id]);
        $this->actingAs($actor);

        return $actor;
    }

    public function test_subject_submission_return_resubmission_and_public_actor_actions(): void
    {
        $subject = $this->subject();
        $this->actor('requester');
        self::assertNull($subject->approvalStatus());
        $first = $subject->submitForApproval('submit-1');
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $first->status);
        self::assertSame($first->requestId, $subject->latestApproval()['uuid']);
        self::assertTrue($subject->submitForApproval('submit-1')->replayed);
        self::assertTrue($subject->hasPendingApproval());
        $this->actor(42)->approve($first->requestId, 'SIGN_OFF', 'sign-head');
        $this->actor('0042')->returnApproval($first->requestId, 'SIGN_OFF', 'Correct narrative', 'return-1');
        $this->actor('requester');
        self::assertTrue($subject->isApprovalReturned());
        $next = $subject->resubmitForApproval('resubmit-1');
        self::assertNotSame($first->requestId, $next->requestId);
        self::assertTrue($subject->resubmitForApproval('resubmit-1')->replayed);
        self::assertSame($next->requestId, $subject->resubmitForApproval('resubmit-1')->requestId);
        $this->assertDatabaseCount('approvals', 2);
        self::assertSame(1, DB::table('approval_votes')->whereNotNull('retained_from_decision_id')->count());
        $this->actor('0042')->approve($next->requestId, 'SIGN_OFF', 'sign-control');
        $this->actor('EMP/CEO')->approve($next->requestId, 'SIGN_OFF', 'sign-ceo');
        $this->actor('requester');
        self::assertTrue($subject->isApprovalAuthorized());
        self::assertCount(2, $subject->approvals());
        self::assertFalse($subject->hasPendingApproval());
        $this->assertDatabaseHas('approvals', ['uuid' => $first->requestId, 'status' => 'RETURNED']);
        $this->assertDatabaseHas('approvals', ['uuid' => $next->requestId, 'subject_id' => 'voucher/001', 'status' => 'AUTHORIZED']);
    }

    public function test_persisted_signature_change_invalidates_retention_even_with_stale_model(): void
    {
        $subject = $this->subject();
        $this->actor('requester');
        $first = $subject->submitForApproval('submit-1');
        $this->actor(42)->approve($first->requestId, 'SIGN_OFF', 'sign-head');
        $this->actor('0042')->returnApproval($first->requestId, 'SIGN_OFF', 'Correct amount', 'return-1');
        FluentSubjectFixture::query()->whereKey($subject->getKey())->update(['amount' => '600000.00']);
        $this->actor('requester');
        $next = $subject->resubmitForApproval('resubmit-1');
        self::assertSame(0, DB::table('approval_votes')->whereNotNull('retained_from_decision_id')->count());
        self::assertNotSame(
            DB::table('approvals')->where('uuid', $first->requestId)->value('signature_fingerprint'),
            DB::table('approvals')->where('uuid', $next->requestId)->value('signature_fingerprint'),
        );
    }

    public function test_configured_single_workspace_uses_fluent_api_without_legacy_http_resolver(): void
    {
        config(['approval.workspace.mode' => 'single', 'approval.workspace.id' => 'airvend']);
        $this->app->forgetInstance(ApprovalHttpWorkspaceResolver::class);
        $subject = $this->subject();
        $this->actor('requester');
        $result = $subject->submitForApproval('single-submit');
        self::assertSame($result->requestId, $subject->latestApproval()['uuid']);
        $this->assertDatabaseHas('approvals', ['workspace_id' => 'airvend', 'uuid' => $result->requestId]);
    }

    public function test_same_subject_and_command_key_are_isolated_between_active_workspaces(): void
    {
        config(['approval.workspace.mode' => 'multi']);
        $resolver = new class implements ApprovalWorkspaceResolver
        {
            public string $workspace = 'airvend';

            public function resolve(): string
            {
                return $this->workspace;
            }
        };
        $this->app->instance(ApprovalWorkspaceResolver::class, $resolver);
        $definitions = require dirname(__DIR__, 2).'/examples/configured-workflows.php';
        $this->app->make(ApprovalWorkflowSeeder::class)->seed(['other-tenant' => $definitions], 'deployment');
        $reference = DB::table('approval_workflows')->where('workspace_id', 'other-tenant')->where('workflow_key', 'PAYMENT_REQUISITION')->value('uuid');
        $this->app->make(ApprovalAssignmentAdministration::class)->sync('other-tenant', 'admin', $reference, 'SIGN_OFF', [
            ['position_key' => 'INTERNAL_CONTROL_AUDIT', 'actor_id' => '0042'],
            ['position_key' => 'MD_CEO', 'actor_id' => 'EMP/CEO'],
        ], 0);
        $a = $this->subject();
        $b = $this->subject(workspace: 'other-tenant');
        $this->actor('requester');
        $first = $a->submitForApproval('same-key');
        $resolver->workspace = 'other-tenant';
        $second = $b->submitForApproval('same-key');
        self::assertNotSame($first->requestId, $second->requestId);
        self::assertSame($second->requestId, $b->latestApproval()['uuid']);
        self::assertTrue($b->submitForApproval('same-key')->replayed);
        $this->assertDatabaseCount('approvals', 2);
        $actor = $this->actor(42);
        self::assertFalse($actor->canApprove($first->requestId, 'SIGN_OFF'));
        $resolver->workspace = 'airvend';
        self::assertTrue($actor->canApprove($first->requestId, 'SIGN_OFF'));
        self::assertFalse($actor->canApprove($second->requestId, 'SIGN_OFF'));
        $this->actor('requester');
        self::assertSame($first->requestId, $a->latestApproval()['uuid']);
        $this->expectException(AuthorizationException::class);
        $b->approvals();
    }

    public function test_console_subject_submission_uses_restored_workspace_and_trusted_actor(): void
    {
        config(['approval.workspace.mode' => 'multi']);
        $this->app->instance(ApprovalWorkspaceResolver::class, new class implements ApprovalWorkspaceResolver
        {
            public function resolve(): string
            {
                return 'airvend';
            }
        });
        $subject = $this->subject();
        $result = $subject->submitForApproval('queued-submit', actorId: 'requester');
        $this->assertDatabaseHas('approvals', ['workspace_id' => 'airvend', 'uuid' => $result->requestId]);
    }

    public function test_dirty_subject_workspace_cannot_be_used_to_cross_tenants(): void
    {
        config(['approval.workspace.mode' => 'multi']);
        $this->app->instance(ApprovalWorkspaceResolver::class, new class implements ApprovalWorkspaceResolver
        {
            public function resolve(): string
            {
                return 'airvend';
            }
        });
        $subject = $this->subject(workspace: 'other-tenant');
        $subject->workspace_id = 'airvend';
        $this->actor('requester');
        $this->expectException(AuthorizationException::class);
        $subject->submitForApproval('forged-owner');
    }

    private function changeSubject(): FluentChangeSubjectFixture
    {
        foreach (['IT_CHANGE_REQUEST', 'IT_CHANGE_REQUEST_EMERGENCY'] as $workflow) {
            $reference = DB::table('approval_workflows')->where('workflow_key', $workflow)->value('uuid');
            $this->app->make(ApprovalAssignmentAdministration::class)->sync('airvend', 'admin', $reference, 'SIGN_OFF', [
                ['position_key' => 'CHANGE_MANAGER_CISO', 'actor_id' => 42],
                ['position_key' => 'PRODUCT_LEAD', 'actor_id' => 'requester'],
                ['position_key' => 'HEAD_OF_OPERATIONS', 'actor_id' => '0042'],
                ['position_key' => 'BUSINESS_SPONSOR', 'actor_id' => 'SPONSOR'],
                ['position_key' => 'CTO', 'actor_id' => 'CTO'],
                ['position_key' => 'MD_CEO', 'actor_id' => 'EMP/CEO'],
            ], 0);
        }

        return FluentChangeSubjectFixture::query()->create([
            'id' => 'CR-001', 'workspace_id' => 'airvend', 'workflow' => 'IT_CHANGE_REQUEST',
            'unit_head_id' => '42', 'maker_id' => 'requester', 'amount' => '0', 'currency' => 'NGN',
        ]);
    }

    public function test_change_request_deferral_resets_signatures_and_replays(): void
    {
        $subject = $this->changeSubject();
        $this->actor('requester');
        $first = $subject->submitForApproval('submit-change');
        $this->assertDatabaseHas('approval_votes', ['actor_id' => 'requester', 'automatic' => true]);
        $this->actor(42)->approve($first->requestId, 'SIGN_OFF', 'sign-change');
        $this->actor('0042')->deferApproval($first->requestId, 'SIGN_OFF', 'Defer implementation', 'defer-change');
        $this->actor('requester');
        self::assertTrue($subject->isApprovalDeferred());
        $next = $subject->resubmitForApproval('resubmit-change');
        self::assertSame($next->requestId, $subject->resubmitForApproval('resubmit-change')->requestId);
        self::assertSame(0, DB::table('approval_votes')->whereNotNull('retained_from_decision_id')->count());
        self::assertSame(2, DB::table('approval_votes')->where('actor_id', 'requester')->count());
        self::assertTrue($subject->hasPendingApproval());
    }

    public function test_reclassification_does_not_silently_select_a_different_workflow(): void
    {
        $subject = $this->changeSubject();
        $this->actor('requester');
        $first = $subject->submitForApproval('submit-1');
        $this->actor('0042')->returnApproval($first->requestId, 'SIGN_OFF', 'Reclassify', 'return-1');
        $subject->update(['workflow' => 'IT_CHANGE_REQUEST_EMERGENCY']);
        $this->actor('requester');
        $this->expectException(DomainException::class);
        $subject->resubmitForApproval('resubmit-1');
    }

    public function test_resubmit_cannot_reuse_initial_submission_key(): void
    {
        $subject = $this->subject();
        $this->actor('requester');
        $first = $subject->submitForApproval('submit-1');
        $this->actor('0042')->returnApproval($first->requestId, 'SIGN_OFF', 'Correct narrative', 'return-1');
        $this->actor('requester');
        $this->expectException(DomainException::class);
        $subject->resubmitForApproval('submit-1');
    }

    public function test_explicit_actor_cannot_impersonate_another_authenticated_actor(): void
    {
        $subject = $this->subject();
        $this->actor('other-requester');
        $this->expectException(AuthorizationException::class);
        $subject->submitForApproval('submit-1', actorId: 'requester');
    }

    public function test_subject_workspace_must_match_authenticated_workspace(): void
    {
        $subject = $this->subject();
        $subject->update(['workspace_id' => 'foreign']);
        $this->actor('requester');
        $this->expectException(AuthorizationException::class);
        $subject->approvals();
    }

    public function test_resubmit_is_restricted_to_original_requester(): void
    {
        $subject = $this->subject();
        $this->actor('requester');
        $first = $subject->submitForApproval('submit-1');
        $this->actor('0042')->returnApproval($first->requestId, 'SIGN_OFF', 'Correct narrative', 'return-1');
        $this->actor('other-requester');
        $this->expectException(DomainException::class);
        $subject->resubmitForApproval('resubmit-1');
    }

    public function test_unpersisted_subject_cannot_submit(): void
    {
        $subject = new FluentSubjectFixture(['workspace_id' => 'airvend', 'workflow' => 'PAYMENT_REQUISITION']);
        $this->actor('requester');
        $this->expectException(\LogicException::class);
        $subject->submitForApproval('submit-1');
    }
}
