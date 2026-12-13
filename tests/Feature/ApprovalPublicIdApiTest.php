<?php

namespace Tetranyble\Approval\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalAudit;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalStage;
use Tetranyble\Approval\Tests\Integration\ApplicationTestAccessGuard;
use Tetranyble\Approval\Tests\Integration\ApplicationTestRuntimeProvider;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalPublicIdApiTest extends TestCase
{
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('approval.http.enabled', true);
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
                return new ApprovalHttpPrincipal('workspace-one', (string) $request->user()->getAuthIdentifier());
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
        $this->actingAs(new GenericUser(['id' => 'reviewer']));
    }

    public function test_every_persisted_model_generates_public_ulid_and_workspace_scope(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'workspace-one']);
        $stage = ApprovalStage::factory()->forApproval($approval)->create();
        self::assertTrue(Str::isUlid($approval->uuid));
        self::assertTrue(Str::isUlid($stage->uuid));
        self::assertSame('uuid', $approval->getRouteKeyName());
        self::assertSame('workspace-one', $stage->workspace_id);
        self::assertNotSame((string) $approval->id, $approval->uuid);
    }

    public function test_public_routes_do_not_accept_internal_ids_or_leak_metadata(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'workspace-one']);
        $other = Approval::factory()->create(['workspace_id' => 'workspace-two']);
        $this->getJson('/api/approvals/'.$approval->uuid)->assertOk()
            ->assertJsonPath('data.uuid', $approval->uuid)
            ->assertJsonMissingPath('data.request_id')
            ->assertJsonMissingPath('data.subject_id')
            ->assertJsonMissingPath('data.storage_version')
            ->assertJsonMissingPath('data.workspace_id');
        $this->getJson('/api/approvals/'.$approval->id)->assertNotFound();
        $this->getJson('/api/approvals/'.$approval->request_id)->assertNotFound();
        $this->getJson('/api/approvals/'.$other->uuid)->assertNotFound();
        $this->getJson('/api/approvals')->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.uuid', $approval->uuid);
    }

    public function test_history_returns_public_ulids_without_raw_event_payload(): void
    {
        $approval = Approval::factory()->create(['workspace_id' => 'workspace-one']);
        ApprovalAudit::factory()->forApproval($approval)->create([
            'event_sequence' => 1,
            'payload' => ['request_id' => $approval->request_id, 'internal_secret' => 123],
        ]);
        $response = $this->getJson('/api/approvals/'.$approval->uuid.'/history')->assertOk();
        self::assertTrue(Str::isUlid($response->json('data.items.0.uuid')));
        $response->assertJsonMissingPath('data.items.0.payload');
        $response->assertJsonMissing(['internal_secret' => 123]);
    }

    public function test_page_cursors_are_ulids_not_numeric_primary_keys(): void
    {
        Approval::factory()->create(['workspace_id' => 'workspace-one']);
        Approval::factory()->create(['workspace_id' => 'workspace-one']);
        $first = $this->getJson('/api/approvals?limit=1')->assertOk();
        $cursor = $first->json('data.next_cursor');
        self::assertTrue(Str::isUlid($cursor));
        $second = $this->getJson('/api/approvals?limit=1&before='.$cursor)->assertOk();
        self::assertNotSame($first->json('data.items.0.uuid'), $second->json('data.items.0.uuid'));
        $this->getJson('/api/approvals?before=1')->assertUnprocessable();
    }
}
