<?php

namespace Tetranyble\Approval\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectQueries;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalHostIntegrationServiceProvider;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalHostIntegrationTest extends TestCase
{
    public function test_host_provider_registers_secure_adapters_without_host_defaults(): void
    {
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
        self::assertTrue($this->app->bound(ApprovalAccessGuard::class));
        self::assertTrue($this->app->bound(ApprovalReadAccessGuard::class));
        self::assertTrue($this->app->bound(ApprovalHttpPrincipalResolver::class));
        self::assertTrue($this->app->bound(ApprovalSubjectQueries::class));
        self::assertFalse($this->app->bound(ApprovalPermissionAuthorizer::class));
        self::assertFalse($this->app->bound(ApprovalHttpWorkspaceResolver::class));
    }

    public function test_permission_backed_guard_fails_closed_and_allows_explicit_ability(): void
    {
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
        $this->app->instance(ApprovalPermissionAuthorizer::class, new class implements ApprovalPermissionAuthorizer
        {
            public function allows(string $actorId, string $workspaceId, string $ability, array $context = []): bool
            {
                return $actorId === 'admin' && $workspaceId === 'w1'
                    && $ability === 'approval.submit' && ($context['workflow_key'] ?? null) === 'LOAN';
            }
        });
        $guard = $this->app->make(ApprovalAccessGuard::class);
        $guard->assertCanSubmit(new SubmitApproval('w1', 'LOAN', 'loan', '42', 'admin', 'cmd-1'));
        $this->expectException(AuthorizationException::class);
        $guard->assertCanSubmit(new SubmitApproval('w2', 'LOAN', 'loan', '42', 'admin', 'cmd-2'));
    }

    public function test_principal_is_resolved_from_authenticated_context_not_input(): void
    {
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
        $this->app->instance(ApprovalHttpWorkspaceResolver::class, new class implements ApprovalHttpWorkspaceResolver
        {
            public function resolve(Request $request, Authenticatable $actor): string
            {
                return 'trusted-workspace';
            }
        });
        $request = Request::create('/api/approvals', 'POST', ['workspace_id' => 'untrusted', 'actor_id' => 'forged']);
        $request->setUserResolver(static fn () => new GenericUser(['id' => 'authenticated']));
        $principal = $this->app->make(ApprovalHttpPrincipalResolver::class)->resolve($request);
        self::assertSame('authenticated', $principal->actorId);
        self::assertSame('trusted-workspace', $principal->workspaceId);
    }

    public function test_principal_resolver_rejects_anonymous_requests(): void
    {
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
        $this->app->instance(ApprovalHttpWorkspaceResolver::class, new class implements ApprovalHttpWorkspaceResolver
        {
            public function resolve(Request $request, Authenticatable $actor): string
            {
                return 'w1';
            }
        });
        $this->expectException(AuthenticationException::class);
        $this->app->make(ApprovalHttpPrincipalResolver::class)->resolve(Request::create('/api/approvals'));
    }

    public function test_model_trait_exposes_stable_internal_subject_identity(): void
    {
        $loan = new class extends Model implements ApprovalSubject
        {
            use HasApprovals;

            public function approvalWorkflowKey(): string
            {
                return 'LOAN';
            }
        };
        $loan->setRawAttributes(['id' => 42, 'workspace_id' => 'w1'], true);
        $loan->exists = true;
        self::assertSame('42', $loan->approvalSubjectId());
        self::assertSame('w1', $loan->approvalWorkspaceId());
        self::assertSame('LOAN', $loan->approvalWorkflowKey());
    }
}
