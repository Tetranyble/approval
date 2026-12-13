<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Support\Facades\Event;
use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalNotificationAudienceRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalActionRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalExceptionReviewRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalLifecyclePublished;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalVetoReviewRequired;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\LaravelApprovalEventPublisher;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalLaravelEventBridgeTest extends TestCase
{
    private function publisher(): LaravelApprovalEventPublisher
    {
        $ids = new class implements ApprovalPublicIdRepository
        {
            public function internalRequestId(string $workspaceId, string $uuid): ?string
            {
                return $workspaceId === 'workspace-a' ? 'private-1' : null;
            }

            public function publicRequestUuid(string $workspaceId, string $requestId): ?string
            {
                return $workspaceId === 'workspace-a' && $requestId === 'private-1'
                    ? '01HZY0ZGNGK0KJEVSTQY8G6W24' : null;
            }
        };
        $audiences = new class implements ApprovalNotificationAudienceRepository
        {
            public function requesterId(string $workspaceId, string $requestId): ?string
            {
                return 'maker-1';
            }

            public function actionablePrincipals(string $workspaceId, string $requestId, string $stageKey, string $triggerEventType): array
            {
                return $triggerEventType === 'STAGE_ACTIVE' ? ['approver-1'] : ['approver-2'];
            }

            public function pendingVetoReviewers(string $workspaceId, string $requestId, string $stageKey): array
            {
                return ['veto-1'];
            }

            public function exceptionReviewIsPending(string $workspaceId, string $requestId, string $stageKey): bool
            {
                return true;
            }
        };

        return new LaravelApprovalEventPublisher($this->app['events'], $ids, $audiences);
    }

    private function event(string $type, array $payload = []): ApprovalOutboxEvent
    {
        return new ApprovalOutboxEvent(
            '01HZY0ZGNGK0KJEVSTQY8G6W24', 'workspace-a', 'private-1', $type,
            'approval:private-1:event:3', $payload,
            new DateTimeImmutable('2026-12-13T12:00:00Z')
        );
    }

    public function test_missing_host_lifecycle_listener_is_an_error_not_an_ack(): void
    {
        $this->expectException(DomainException::class);
        $this->publisher()->publish($this->event('REQUEST_SUBMITTED'));
    }

    public function test_stage_event_exposes_public_ulid_and_actionable_actor_only(): void
    {
        $lifecycle = [];
        $actions = [];
        Event::listen(ApprovalLifecyclePublished::class, static function (ApprovalLifecyclePublished $event) use (&$lifecycle): void {
            $lifecycle[] = $event;
        });
        Event::listen(ApprovalActionRequired::class, static function (ApprovalActionRequired $event) use (&$actions): void {
            $actions[] = $event;
        });
        $publisher = $this->publisher();
        $publisher->publish($this->event('STAGE_ACTIVE', ['stage_key' => 'REVIEW', 'request_id' => 'private-1']));
        self::assertCount(1, $lifecycle);
        self::assertCount(1, $actions);
        self::assertSame('approver-1', $actions[0]->principalId);
        self::assertSame('01HZY0ZGNGK0KJEVSTQY8G6W24', $actions[0]->approvalUuid);
        self::assertFalse(property_exists($lifecycle[0], 'requestId'));
        self::assertFalse(array_key_exists('request_id', $lifecycle[0]->context));
        $publisher->publish($this->event('DECISION_RECORDED', ['stage_key' => 'REVIEW']));
        self::assertCount(2, $actions);
        self::assertSame('approver-2', $actions[1]->principalId);
        self::assertNotSame($actions[0]->idempotencyKey, $actions[1]->idempotencyKey);
    }

    public function test_veto_reviewer_gets_a_separate_notification_intent(): void
    {
        Event::listen(ApprovalLifecyclePublished::class, static fn () => null);
        $received = [];
        Event::listen(ApprovalVetoReviewRequired::class, static function (ApprovalVetoReviewRequired $event) use (&$received): void {
            $received[] = $event;
        });
        $this->publisher()->publish($this->event('STAGE_ACTIVE', ['stage_key' => 'REVIEW']));
        self::assertCount(1, $received);
        self::assertSame('veto-1', $received[0]->reviewerId);
    }

    public function test_replay_uses_the_same_per_actor_action_key(): void
    {
        Event::listen(ApprovalLifecyclePublished::class, static fn () => null);
        $received = [];
        Event::listen(ApprovalActionRequired::class, static function (ApprovalActionRequired $event) use (&$received): void {
            $received[] = $event->idempotencyKey;
        });
        $publisher = $this->publisher();
        $event = $this->event('STAGE_ACTIVE', ['stage_key' => 'REVIEW']);
        $publisher->publish($event);
        $publisher->publish($event);
        self::assertSame($received[0], $received[1]);
    }

    public function test_exception_review_event_uses_handler_without_fabricated_reviewer(): void
    {
        Event::listen(ApprovalLifecyclePublished::class, static fn () => null);
        $received = [];
        Event::listen(ApprovalExceptionReviewRequired::class, static function (ApprovalExceptionReviewRequired $event) use (&$received): void {
            $received[] = $event;
        });
        $this->publisher()->publish($this->event('APPROVAL_EXCEPTION_REVIEW_REQUIRED', [
            'stage_key' => 'RISK', 'handler_key' => 'COMPLIANCE',
        ]));
        self::assertCount(1, $received);
        self::assertSame('COMPLIANCE', $received[0]->handlerKey);
        self::assertFalse(property_exists($received[0], 'reviewerId'));
    }
}
