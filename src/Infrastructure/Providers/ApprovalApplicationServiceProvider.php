<?php

namespace Tetranyble\Approval\Infrastructure\Providers;

use Illuminate\Support\ServiceProvider;
use Tetranyble\Approval\Application\Port\In\ApprovalActorEligibility;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalAssignmentAdministration;
use Tetranyble\Approval\Application\Port\In\ApprovalDelegationAdministration;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowSeeder;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Port\Out\ApprovalIdGenerator;
use Tetranyble\Approval\Application\Port\Out\Persistence\BusinessExecutionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\TimeoutDeliveryOutbox;
use Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender;
use Tetranyble\Approval\Application\Services\ApprovalApplicationService;
use Tetranyble\Approval\Application\Services\ApprovalAssignmentAdministrationService;
use Tetranyble\Approval\Application\Services\ApprovalBusinessExecutionWorker;
use Tetranyble\Approval\Application\Services\ApprovalDelegationAdministrationService;
use Tetranyble\Approval\Application\Services\ApprovalExceptionReviewRegistrar;
use Tetranyble\Approval\Application\Services\ApprovalGeneralOutboxDispatcher;
use Tetranyble\Approval\Application\Services\ApprovalQueryService;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutDeliveryWorker;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutProcessor;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutRegistrar;
use Tetranyble\Approval\Application\Services\ApprovalWorkflowAdministrationService;
use Tetranyble\Approval\Application\Services\ApprovalWorkflowSeedService;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\Resolvers\DynamicResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\GroupResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\HierarchyResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\RoleResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\UserResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Clock\SystemApprovalClock;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Identity\RandomApprovalIdGenerator;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\LaravelApprovalEventPublisher;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Notification\LaravelApprovalTimeoutReminderSender;

/**
 * Intentionally does not register a permissive ApprovalAccessGuard or
 * arbitrary ApprovalRuntimeProvider. The host app MUST supply both.
 * It must also register the same custom rules and handler keys with
 * WorkflowCompiler and its associated domain evaluators.
 */
class ApprovalApplicationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ApprovalTimeoutRegistrar::class);
        $this->app->bind(ApprovalExceptionReviewRegistrar::class);
        $this->app->bind(ApprovalTimeoutProcessor::class);
        // No default reminder sender is installed. Host must bind TimeoutReminderSender.
        // Escalation handlers must be tagged by the host as approval.timeout.escalation.
        $this->app->bind(ApprovalTimeoutDeliveryWorker::class, static function ($app) {
            return new ApprovalTimeoutDeliveryWorker(
                $app->make(TimeoutDeliveryOutbox::class),
                $app->make(ApprovalClock::class),
                $app->make(TimeoutReminderSender::class),
                $app->tagged('approval.timeout.escalation'),
                maxAttempts: (int) $app['config']->get('approval.timeout_delivery_max_attempts', 6),
                baseRetrySeconds: (int) $app['config']->get('approval.timeout_retry_seconds', 60),
                leaseSeconds: (int) $app['config']->get('approval.timeout_lease_seconds', 120),
            );
        });
        // Hosts may replace this binding to supply dynamic assignment providers.
        $this->app->bindIf(AssignmentEngine::class, static fn () => new AssignmentEngine([
            new UserResolver, new RoleResolver, new GroupResolver,
            new HierarchyResolver, new DynamicResolver([]),
        ]));
        $this->app->bind(ApprovalDelegationAdministration::class,
            ApprovalDelegationAdministrationService::class);
        $this->app->bind(ApprovalBusinessExecutionWorker::class, static function ($app) {
            return new ApprovalBusinessExecutionWorker(
                $app->make(BusinessExecutionRepository::class),
                $app->make(ApprovalClock::class),
                $app->tagged('approval.business.handlers'),
                maxAttempts: (int) $app['config']->get('approval.business_execution_max_attempts', 8),
                baseRetrySeconds: (int) $app['config']->get('approval.business_execution_retry_seconds', 60),
                leaseSeconds: (int) $app['config']->get('approval.business_execution_lease_seconds', 120),
            );
        });
        // Optional host-facing Laravel event adapter; never overrides a custom broker publisher.
        if ((bool) $this->app['config']->get('approval.events.laravel_bridge_enabled', false)) {
            $this->app->bindIf(
                ApprovalEventPublisher::class,
                LaravelApprovalEventPublisher::class,
            );
        }
        if ((bool) $this->app['config']->get('approval.events.laravel_reminders_enabled', false)) {
            $this->app->bindIf(
                TimeoutReminderSender::class,
                LaravelApprovalTimeoutReminderSender::class,
            );
        }
        // The host MUST supply ApprovalEventPublisher. No fake/no-op publisher is registered.
        $this->app->bind(ApprovalGeneralOutboxDispatcher::class, static function ($app) {
            return new ApprovalGeneralOutboxDispatcher(
                $app->make(GeneralOutboxDeliveryRepository::class),
                $app->make(ApprovalClock::class),
                $app->make(ApprovalEventPublisher::class),
                maxAttempts: (int) $app['config']->get('approval.general_outbox_max_attempts', 8),
                baseRetrySeconds: (int) $app['config']->get('approval.general_outbox_retry_seconds', 60),
                leaseSeconds: (int) $app['config']->get('approval.general_outbox_lease_seconds', 120),
            );
        });
        $this->app->bind(ApprovalAssignmentAdministration::class, ApprovalAssignmentAdministrationService::class);
        $this->app->bind(ApprovalActorEligibility::class, ApprovalApplicationService::class);
        $this->app->bind(ApprovalApplication::class, ApprovalApplicationService::class);
        $this->app->bind(ApprovalRevisionApplication::class, ApprovalApplicationService::class);
        $this->app->bind(ApprovalWorkflowSeeder::class, ApprovalWorkflowSeedService::class);
        $this->app->bind(ApprovalWorkflowAdministration::class,
            ApprovalWorkflowAdministrationService::class);
        $this->app->bind(ApprovalQueries::class,
            ApprovalQueryService::class);
        $this->app->bind(ApprovalClock::class, SystemApprovalClock::class);
        $this->app->bind(ApprovalIdGenerator::class, RandomApprovalIdGenerator::class);
    }
}
