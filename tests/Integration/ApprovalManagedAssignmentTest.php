<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\Port\In\ApprovalActor;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowSeeder;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalActorDirectory;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalIdGenerator;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes\ApprovalApiRoutes;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovalActions;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalManagedAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private string $workflowReference;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(ApprovalClock::class, new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z')));
        $this->app->instance(ApprovalIdGenerator::class, new ApplicationTestIdGenerator);
        $this->app->instance(ApprovalRuntimeProvider::class, new class extends ApplicationTestRuntimeProvider
        {
            public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
            {
                $data = parent::stage($identity, $stageKey, $at);
                $data->selectedActors = ['UNIT_HEAD' => 42];
                $data->directory = new DirectorySnapshot($identity->workspaceId, [
                    new Person('42', $identity->workspaceId, true),
                    new Person('0042', $identity->workspaceId, true),
                    new Person('EMP/CEO', $identity->workspaceId, true),
                ]);

                return $data;
            }
        });
        $this->app->instance(ApprovalAccessGuard::class, new class extends ApplicationTestAccessGuard
        {
            public function assertCanVote(ApprovalRequestIdentity $identity, string $stageKey, string $actorId): void
            {
                if (! in_array($actorId, ['42', '0042', 'EMP/CEO'], true)) {
                    throw new AuthorizationException;
                }
            }
        });
        $this->app->instance(WorkflowAdministrationGuard::class, new class implements WorkflowAdministrationGuard
        {
            public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null): void
            {
                if ($workspaceId !== 'workspace-1' || $actorId !== 'admin') {
                    throw new AuthorizationException;
                }
            }
        });
        $this->app->instance(ApprovalActorDirectory::class, new class implements ApprovalActorDirectory
        {
            public function assertAssignable(string $workspaceId, string $actorId): void
            {
                if ($workspaceId !== 'workspace-1' || ! in_array($actorId, ['42', '0042', 'EMP/CEO'], true)) {
                    throw new DomainException('Actor is unavailable');
                }
            }
        });
        $this->app->instance(ApprovalHttpPrincipalResolver::class, new class implements ApprovalHttpPrincipalResolver
        {
            public function resolve(Request $request): ApprovalHttpPrincipal
            {
                $actor = $request->user();

                return new ApprovalHttpPrincipal('workspace-1', (string) ($actor instanceof ApprovalActor ? $actor->getApprovalActorId() : $actor->getAuthIdentifier()));
            }
        });
        config(['approval.http.workflow_administration_enabled' => true]);
        ApprovalApiRoutes::register('api/approvals', ['auth']);
        $this->actingAs(new GenericUser(['id' => 'admin']));
        $this->app->make(ApprovalWorkflowSeeder::class)->seed(['workspace-1' => [$this->definition()]], 'deployment');
        $this->workflowReference = DB::table('approval_workflows')->value('uuid');
    }

    private function definition(): array
    {
        return [
            'workflow_key' => 'REQUISITION', 'version_id' => 'v1',
            'stages' => [[
                'key' => 'SIGN_OFF', 'depends_on' => [], 'authorization' => ['mode' => 'MANUAL'],
                'decision' => ['type' => 'ALL'], 'coordination' => 'PARALLEL',
                'assignment' => ['strategy' => 'CONFIGURED', 'positions' => [
                    ['key' => 'UNIT_HEAD', 'name' => 'Unit head', 'source' => 'REQUEST'],
                    ['key' => 'CONTROL', 'name' => 'Control', 'source' => 'MANAGED'],
                    ['key' => 'CEO', 'name' => 'CEO', 'source' => 'MANAGED'],
                ]],
                'rejection' => [['type' => 'ANY_REJECT']], 'timeout' => [], 'delegation' => 'DISABLED', 'sod' => [],
            ]],
        ];
    }

    private function path(): string
    {
        return '/api/approvals/workflows/versions/'.$this->workflowReference.'/stages/SIGN_OFF/assignments';
    }

    private function assign(string|int $control, int $revision): void
    {
        $this->putJson($this->path(), ['assignments' => [
            ['position_key' => 'CONTROL', 'actor_id' => $control],
            ['position_key' => 'CEO', 'actor_id' => 'EMP/CEO'],
        ]], ['If-Match' => '"'.$revision.'"'])->assertOk()->assertJsonPath('data.revision', $revision + 1);
    }

    private function submit(string $key = 'submit-1'): string
    {
        return $this->app->make(ApprovalApplication::class)->submit(new SubmitApproval(
            'workspace-1', 'REQUISITION', 'voucher', $key, 'requester', $key,
        ))->requestId;
    }

    private function actor(string|int $id): ApprovalActor
    {
        return new class(['id' => 'login-id', 'approval_actor' => $id]) extends GenericUser implements ApprovalActor
        {
            use HasApprovalActions;

            public function getApprovalActorId(): string|int
            {
                return $this->approval_actor;
            }
        };
    }

    public function test_seeded_positions_accept_mixed_actor_ids_and_freeze_distinct_slots(): void
    {
        $this->getJson($this->path())->assertOk()->assertJsonPath('data.revision', 0)->assertJsonCount(3, 'data.positions');
        $this->assign(42, 0);
        $old = $this->submit();
        $repository = $this->app->make(ApprovalAssignmentRepository::class);
        $frozen = $repository->findForStage('workspace-1', $old, 'SIGN_OFF');
        self::assertCount(2, $frozen->slots);
        self::assertSame(['CEO' => 'EMP/CEO', 'CONTROL' => '42', 'UNIT_HEAD' => '42'], $frozen->positionActors);
        $this->assign('0042', 1);
        $next = $this->submit('submit-2');
        self::assertCount(3, $repository->findForStage('workspace-1', $next, 'SIGN_OFF')->slots);
        self::assertSame('42', $repository->findForStage('workspace-1', $old, 'SIGN_OFF')->positionActors['CONTROL']);
        $this->getJson($this->path().'/history')->assertOk()->assertJsonCount(2, 'data');
        $this->app->make(ApprovalWorkflowSeeder::class)->seed(['workspace-1' => [$this->definition()]], 'deployment', true);
        $this->getJson($this->path())->assertOk()->assertJsonPath('data.revision', 2);
    }

    public function test_incomplete_or_foreign_actor_configuration_fails_closed(): void
    {
        $this->putJson($this->path(), ['assignments' => [['position_key' => 'CONTROL', 'actor_id' => 'unknown']]], ['If-Match' => '"0"'])->assertStatus(409);
        $this->putJson($this->path(), ['assignments' => [['position_key' => 'UNIT_HEAD', 'actor_id' => 42]]], ['If-Match' => '"0"'])->assertStatus(422);
        try {
            $this->submit();
            self::fail('Incomplete assignment should block submission');
        } catch (DomainException) {
            $this->assertDatabaseCount('approvals', 0);
        }
    }

    public function test_detach_requires_current_revision_and_preserves_audit(): void
    {
        $this->assign(42, 0);
        $this->putJson($this->path(), ['assignments' => []], ['If-Match' => '"0"'])->assertStatus(409);
        $this->putJson($this->path(), ['assignments' => []], ['If-Match' => '"1"'])->assertOk()->assertJsonPath('data.revision', 2);
        $this->getJson($this->path().'/history')->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs(new GenericUser(['id' => 'unauthorized']));
        $this->getJson($this->path())->assertForbidden();
    }

    public function test_authenticated_actor_trait_resolves_direct_slot_without_host_uuid(): void
    {
        $this->assign(42, 0);
        $id = $this->submit();
        $reference = DB::table('approvals')->where('request_id', $id)->value('uuid');
        $actor = $this->actor(42);
        $this->actingAs($actor);
        self::assertTrue($actor->canApprove($reference, 'SIGN_OFF'));
        self::assertFalse($this->actor('0042')->canApprove($reference, 'SIGN_OFF'));
        self::assertSame(ApprovalRequestStatus::IN_PROGRESS, $actor->approve($reference, 'SIGN_OFF', 'approve-42')->status);
        self::assertFalse($actor->canApprove($reference, 'SIGN_OFF'));
        $ceo = $this->actor('EMP/CEO');
        $this->actingAs($ceo);
        self::assertSame(ApprovalRequestStatus::AUTHORIZED, $ceo->approve($reference, 'SIGN_OFF', 'approve-ceo')->status);
        $this->assertDatabaseCount('approval_votes', 2);
    }
}
