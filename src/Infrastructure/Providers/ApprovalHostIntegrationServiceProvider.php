<?php

namespace Tetranyble\Approval\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectQueries;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalDelegationAdministrationGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalExceptionReviewGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalVetoAccessGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalSubjectLookup;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Application\Services\ApprovalSubjectApplicationService;
use Tetranyble\Approval\Application\Services\ApprovalSubjectQueryService;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Contracts\ApprovalHttpPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\LaravelAuthenticatedApprovalPrincipalResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\PermissionBasedApprovalAccessGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\PermissionBasedApprovalExceptionReviewGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\PermissionBasedApprovalReadAccessGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\PermissionBasedApprovalVetoAccessGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\PermissionBasedDelegationAdministrationGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization\PermissionBasedWorkflowAdministrationGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalSubjectLookup;

/**
 * Explicit opt-in host convenience bindings. The host MUST supply:
 * ApprovalPermissionAuthorizer and ApprovalRuntimeProvider, plus workspace
 * resolution as required by the configured mode. No allow-all defaults.
 */
class ApprovalHostIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $bindings = [
            ApprovalAccessGuard::class => PermissionBasedApprovalAccessGuard::class,
            ApprovalReadAccessGuard::class => PermissionBasedApprovalReadAccessGuard::class,
            ApprovalVetoAccessGuard::class => PermissionBasedApprovalVetoAccessGuard::class,
            ApprovalExceptionReviewGuard::class => PermissionBasedApprovalExceptionReviewGuard::class,
            WorkflowAdministrationGuard::class => PermissionBasedWorkflowAdministrationGuard::class,
            ApprovalDelegationAdministrationGuard::class => PermissionBasedDelegationAdministrationGuard::class,
            ApprovalHttpPrincipalResolver::class => LaravelAuthenticatedApprovalPrincipalResolver::class,
            ApprovalSubjectApplication::class => ApprovalSubjectApplicationService::class,
            ApprovalSubjectQueries::class => ApprovalSubjectQueryService::class,
        ];

        foreach ($bindings as $port => $adapter) {
            // Applications may bind specialized implementations before or after this provider.
            if (! $this->app->bound($port)) {
                $this->app->bind($port, $adapter);
            }
        }

        if (! $this->app->bound(ApprovalSubjectLookup::class)) {
            $this->app->bind(ApprovalSubjectLookup::class, static function ($app) {
                return new EloquentApprovalSubjectLookup(
                    $app['config']->get('approval.persistence_connection')
                );
            });
        }
    }
}
