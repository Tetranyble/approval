<?php

namespace Tetranyble\Approval\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalExceptionReviewRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalQueryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalExceptionReviewRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalQueryRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Providers\ApprovalServiceProvider;
use Tetranyble\Approval\Tests\Integration\ApplicationTestAccessGuard;
use Tetranyble\Approval\Tests\Integration\ApplicationTestRuntimeProvider;
use Tetranyble\Approval\Tests\TestCase;

class PackageRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_package_migrates_and_resolves_public_port(): void
    {
        self::assertTrue(Schema::hasTable('approvals'));
        self::assertTrue(Schema::hasTable('approval_veto_reviews'));
        self::assertTrue(Schema::hasTable('approval_exception_reviews'));
        self::assertTrue(Schema::hasTable('approval_assignment_slots'));
        self::assertFalse($this->app->bound(ApprovalReadAccessGuard::class));
        self::assertFalse($this->app->bound(ApprovalHttpPrincipalResolver::class));
        self::assertInstanceOf(
            EloquentApprovalQueryRepository::class,
            $this->app->make(ApprovalQueryRepository::class)
        );
        self::assertInstanceOf(EloquentApprovalExceptionReviewRepository::class, $this->app->make(ApprovalExceptionReviewRepository::class));
        self::assertFalse($this->app->bound(ApprovalExceptionReviewGuard::class));
        self::assertInstanceOf(EloquentApprovalRequestRepository::class, $this->app->make(ApprovalRequestRepository::class));
        self::assertFalse($this->app->bound(ApprovalAccessGuard::class));
        self::assertFalse($this->app->bound(ApprovalRuntimeProvider::class));
        $this->app->bind(ApprovalAccessGuard::class, ApplicationTestAccessGuard::class);
        $this->app->bind(ApprovalRuntimeProvider::class, ApplicationTestRuntimeProvider::class);
        self::assertInstanceOf(ApprovalApplication::class, $this->app->make(ApprovalApplication::class));
    }

    public function test_package_exposes_an_opt_in_migration_publish_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(
            ApprovalServiceProvider::class,
            'approval-migrations',
        );

        self::assertCount(1, $paths);
        self::assertSame(
            realpath(dirname(__DIR__, 2).'/database/migrations'),
            realpath((string) array_key_first($paths)),
        );
        self::assertSame(database_path('migrations'), array_values($paths)[0]);
    }
}
