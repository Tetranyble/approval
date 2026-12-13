<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Notification;

use DomainException;
use Illuminate\Contracts\Events\Dispatcher;
use Tetranyble\Approval\Application\DTO\TimeoutDelivery;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Application\Port\Out\TimeoutReminderSender;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalReminderDue;

/** Optional bridge for reminder action intents. Escalation handlers remain explicit. */
readonly class LaravelApprovalTimeoutReminderSender implements TimeoutReminderSender
{
    public function __construct(
        private Dispatcher $events,
        private ApprovalPublicIdRepository $ids,
    ) {}

    public function send(TimeoutDelivery $delivery): void
    {
        if ($delivery->type !== TimeoutActionType::REMIND) {
            throw new DomainException('This sender accepts reminder actions only');
        }
        if (! $this->events->hasListeners(ApprovalReminderDue::class)) {
            throw new DomainException('Register an ApprovalReminderDue listener before enabling Laravel reminders');
        }
        $uuid = $this->ids->publicRequestUuid($delivery->workspaceId, $delivery->requestId);
        if ($uuid === null) {
            throw new DomainException('Reminder request has no public ULID');
        }
        $this->events->dispatch(new ApprovalReminderDue(
            $delivery->workspaceId, $uuid, $delivery->stageKey,
            $delivery->actionId, $delivery->idempotencyKey, $delivery->dueAt,
        ));
    }
}
