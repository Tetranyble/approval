<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Routes\ApprovalApiRoutes;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalWorkflowHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('approval.http.workflow_administration_enabled', true);
        $this->app->bind(WorkflowAdministrationGuard::class, static fn () => new class implements WorkflowAdministrationGuard
        {
            public function assertCanManage(string $workspaceId, string $actorId, string $operation, ?string $workflowKey = null): void
            {
                if ($actorId !== 'admin' || $workspaceId !== 'workspace-1') {
                    throw new AuthorizationException('Denied workflow administration');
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

    private function stages(): array
    {
        return [[
            'key' => 'CHECK', 'depends_on' => [],
            'authorization' => ['mode' => 'MANUAL'],
            'decision' => ['type' => 'ANY_ONE'],
            'assignment' => ['strategy' => 'USER', 'user_ids' => ['alice']],
            'coordination' => 'SEQUENTIAL',
            'rejection' => [['type' => 'ANY_REJECT']],
            'timeout' => [], 'delegation' => 'DISABLED',
            'sod' => [['type' => 'NO_SELF_APPROVAL']],
        ]];
    }

    public function test_draft_validation_publication_retirement_and_public_identifiers(): void
    {
        $create = $this->postJson('/api/approvals/workflows/drafts', [
            'workflow_key' => 'LOAN', 'version_id' => 'v1', 'stages' => $this->stages(),
        ]);
        $create->assertCreated()->assertJsonPath('data.revision', 1);
        $draftUuid = $create->json('data.uuid');
        self::assertMatchesRegularExpression('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $draftUuid);
        self::assertArrayNotHasKey('id', $create->json('data'));
        self::assertArrayNotHasKey('workspace_id', $create->json('data'));

        $this->postJson('/api/approvals/workflows/drafts/'.$draftUuid.'/validate')->assertOk()
            ->assertJsonPath('valid', true);
        $this->postJson('/api/approvals/workflows/drafts/'.$draftUuid.'/publish', [], ['If-Match' => '"1"'])
            ->assertCreated()->assertJsonPath('data.is_current', true);
        $versions = $this->getJson('/api/approvals/workflows/versions?workflow_key=LOAN');
        $versions->assertOk()->assertJsonCount(1, 'data');
        $versionUuid = $versions->json('data.0.uuid');
        $this->postJson('/api/approvals/workflows/versions/'.$versionUuid.'/retire', [
            'reason_code' => 'ADMIN_REQUEST',
        ])->assertOk()->assertJsonPath('data.is_current', false);
    }

    public function test_cannot_publish_with_a_stale_if_match_header(): void
    {
        $create = $this->postJson('/api/approvals/workflows/drafts', [
            'workflow_key' => 'LOAN', 'version_id' => 'v1', 'stages' => $this->stages(),
        ])->assertCreated();
        $uuid = $create->json('data.uuid');
        $this->putJson('/api/approvals/workflows/drafts/'.$uuid, ['stages' => $this->stages()], [
            'If-Match' => '"1"',
        ])->assertOk()->assertJsonPath('data.revision', 2);
        $this->postJson('/api/approvals/workflows/drafts/'.$uuid.'/publish', [], [
            'If-Match' => '"1"',
        ])->assertStatus(409);
    }

    public function test_host_guard_denies_unauthorized_administration(): void
    {
        $this->actingAs(new GenericUser(['id' => 'viewer']));
        $this->getJson('/api/approvals/workflows/drafts')->assertForbidden();
    }
}
