<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalSubjectOwnershipResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalWorkspaceContext;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalHostIntegrationServiceProvider;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalWorkspaceResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'sqlite') {
            self::markTestSkipped('Host fixture requires transactional SQLite DDL.');
        }
        Schema::create('workspace_resolution_subjects', function (Blueprint $table): void {
            $table->id();
            $table->string('owner')->nullable();
        });
        Schema::create('workspace_resolution_columnless', function (Blueprint $table): void {
            $table->id();
        });
        $this->app->register(ApprovalHostIntegrationServiceProvider::class);
    }

    private function subject(bool $columnless = false): Model&ApprovalSubject
    {
        $subject = new class extends Model implements ApprovalSubject
        {
            use HasApprovals;

            public $timestamps = false;

            protected $guarded = [];

            public function approvalWorkflowKey(): string
            {
                return 'TEST';
            }
        };
        $subject->setTable($columnless ? 'workspace_resolution_columnless' : 'workspace_resolution_subjects');
        if (! $columnless) {
            $subject->owner = '0042';
        }
        $subject->save();

        return $subject;
    }

    public function test_columnless_single_workspace_and_authenticated_principal(): void
    {
        config(['approval.workspace.mode' => 'single', 'approval.workspace.id' => 42]);
        $subject = $this->subject(true);
        self::assertSame('42', $subject->approvalWorkspaceId());
        $request = Request::create('/approval', 'POST', ['workspace_id' => 'forged']);
        $request->setUserResolver(static fn () => new GenericUser(['id' => 7]));
        $principal = $this->app->make(ApprovalHttpContext::class)->principal($request);
        self::assertSame('42', $principal->workspaceId);
        self::assertSame('7', $principal->actorId);
    }

    public function test_missing_single_id_fails_closed(): void
    {
        config(['approval.workspace.mode' => 'single', 'approval.workspace.id' => null]);
        $this->expectException(LogicException::class);
        $this->subject(true)->approvalWorkspaceId();
    }

    public function test_missing_multi_resolver_never_falls_back_to_configured_id(): void
    {
        config(['approval.workspace.mode' => 'multi', 'approval.workspace.id' => 'fallback']);
        $this->expectException(LogicException::class);
        $this->app->make(ApprovalWorkspaceContext::class)->resolve();
    }

    public function test_configured_resolver_and_custom_attribute_preserve_opaque_identity(): void
    {
        config(['approval.workspace.mode' => 'multi', 'approval.workspace.resolver' => WorkspaceResolutionFixture::class, 'approval.workspace.attribute' => 'owner']);
        $subject = $this->subject();
        $resolver = new WorkspaceResolutionFixture;
        $this->app->instance(WorkspaceResolutionFixture::class, $resolver);
        self::assertSame('0042', $subject->approvalWorkspaceId());
        $resolver->workspace = 42;
        self::assertSame('42', $this->app->make(ApprovalWorkspaceContext::class)->resolve());
        $this->expectException(AuthorizationException::class);
        $subject->approvalWorkspaceId();
    }

    public function test_cleared_worker_context_is_not_reused(): void
    {
        config(['approval.workspace.mode' => 'multi']);
        $resolver = new WorkspaceResolutionFixture;
        $this->app->instance(ApprovalWorkspaceResolver::class, $resolver);
        $context = $this->app->make(ApprovalWorkspaceContext::class);
        self::assertSame('0042', $context->resolve());
        $resolver->workspace = 42;
        self::assertSame('42', $context->resolve());
        $resolver->workspace = '';
        $this->expectException(AuthorizationException::class);
        $context->resolve();
    }

    public function test_stale_subject_owner_is_rechecked_in_database(): void
    {
        config(['approval.workspace.mode' => 'multi', 'approval.workspace.resolver' => WorkspaceResolutionFixture::class, 'approval.workspace.attribute' => 'owner']);
        $subject = $this->subject();
        DB::table($subject->getTable())->where('id', $subject->getKey())->update(['owner' => 'different']);
        $this->expectException(AuthorizationException::class);
        $subject->approvalWorkspaceId();
    }

    public function test_columnless_multi_workspace_requires_trusted_ownership_adapter(): void
    {
        config(['approval.workspace.mode' => 'multi', 'approval.workspace.resolver' => WorkspaceResolutionFixture::class]);
        $this->expectException(AuthorizationException::class);
        $this->subject(true)->approvalWorkspaceId();
    }

    public function test_custom_ownership_adapter_must_match_active_context(): void
    {
        config(['approval.workspace.mode' => 'multi', 'approval.workspace.resolver' => WorkspaceResolutionFixture::class]);
        $this->app->instance(ApprovalSubjectOwnershipResolver::class, new class implements ApprovalSubjectOwnershipResolver
        {
            public function resolve(Model $subject): string
            {
                return '0042';
            }
        });
        $subject = $this->subject(true);
        self::assertSame('0042', $subject->approvalWorkspaceId());
        $this->app->instance(ApprovalWorkspaceResolver::class, new class implements ApprovalWorkspaceResolver
        {
            public function resolve(): int
            {
                return 42;
            }
        });
        $this->expectException(AuthorizationException::class);
        $subject->approvalWorkspaceId();
    }

    public function test_custom_http_principal_cannot_bypass_workspace_context(): void
    {
        config(['approval.workspace.mode' => 'single', 'approval.workspace.id' => '0042']);
        $this->app->instance(ApprovalHttpPrincipalResolver::class, new class implements ApprovalHttpPrincipalResolver
        {
            public function resolve(Request $request): ApprovalHttpPrincipal
            {
                return new ApprovalHttpPrincipal('42', '7');
            }
        });
        $request = Request::create('/approval');
        $request->setUserResolver(static fn () => new GenericUser(['id' => 7]));
        $this->expectException(AuthorizationException::class);
        $this->app->make(ApprovalHttpContext::class)->principal($request);
    }
}
