<?php

namespace Tetranyble\Approval\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalAuditJournal;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalCommandReceiptRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalExceptionReviewRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalNotificationAudienceRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalQueryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalRequestRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTimeoutActionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\BusinessExecutionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\DelegationAdministrationRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\DelegationAuthorityRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ManagedAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\PublishedWorkflowRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\TimeoutDeliveryOutbox;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowAdministrationRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowSeedRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalAuditJournal;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalCommandReceiptRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalExceptionReviewRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalNotificationAudienceRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalQueryRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalRequestRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalTimeoutActionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentBusinessExecutionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAdministrationRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentDelegationAuthorityRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentGeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentManagedAssignmentRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentPublishedWorkflowRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentTimeoutDeliveryOutbox;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentWorkflowAdministrationRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Transactions\LaravelApprovalTransactionManager;

class ApprovalPersistenceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $bindings = [
            ApprovalNotificationAudienceRepository::class => EloquentApprovalNotificationAudienceRepository::class,
            GeneralOutboxDeliveryRepository::class => EloquentGeneralOutboxDeliveryRepository::class,
            DelegationAdministrationRepository::class => EloquentDelegationAdministrationRepository::class,
            BusinessExecutionRepository::class => EloquentBusinessExecutionRepository::class,
            ApprovalPublicIdRepository::class => EloquentApprovalPublicIdRepository::class,
            ApprovalTimeoutActionRepository::class => EloquentApprovalTimeoutActionRepository::class,
            TimeoutDeliveryOutbox::class => EloquentTimeoutDeliveryOutbox::class,
            ApprovalExceptionReviewRepository::class => EloquentApprovalExceptionReviewRepository::class,
            WorkflowAdministrationRepository::class => EloquentWorkflowAdministrationRepository::class,
            WorkflowSeedRepository::class => EloquentWorkflowAdministrationRepository::class,
            ApprovalRequestRepository::class => EloquentApprovalRequestRepository::class,
            ApprovalQueryRepository::class => EloquentApprovalQueryRepository::class,
            PublishedWorkflowRepository::class => EloquentPublishedWorkflowRepository::class,
            ApprovalAssignmentRepository::class => EloquentApprovalAssignmentRepository::class,
            ManagedAssignmentRepository::class => EloquentManagedAssignmentRepository::class,
            DelegationAuthorityRepository::class => EloquentDelegationAuthorityRepository::class,
            ApprovalAuditJournal::class => EloquentApprovalAuditJournal::class,
            ApprovalOutbox::class => EloquentApprovalOutbox::class,
            ApprovalCommandReceiptRepository::class => EloquentApprovalCommandReceiptRepository::class,
            ApprovalTransactionManager::class => LaravelApprovalTransactionManager::class,
        ];

        foreach ($bindings as $port => $adapter) {
            $this->app->bind(
                $port,
                static fn ($app) => new $adapter(
                    $app['config']->get('approval.persistence_connection')
                )
            );
        }
    }
}
