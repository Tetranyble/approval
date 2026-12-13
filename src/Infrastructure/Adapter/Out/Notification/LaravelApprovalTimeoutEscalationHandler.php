<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Notification;

use DomainException;
use Illuminate\Contracts\Events\Dispatcher;
use Tetranyble\Approval\Application\DTO\TimeoutDelivery;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging\Events\ApprovalEscalationDue;

/** Register per configured escalation key; never grants or reassigns approval authority. */
class LaravelApprovalTimeoutEscalationHandler extends AbstractTimeoutEscalationHandler
{
    public function __construct(
        string $handlerKey,
        private Dispatcher $events,
        private ApprovalPublicIdRepository $ids,
    ) {
        parent::__construct($handlerKey);
    }

    protected function escalateIdempotently(TimeoutDelivery $delivery): void
    {
        if (! $this->events->hasListeners(ApprovalEscalationDue::class)) {
            throw new DomainException('Register an ApprovalEscalationDue listener before enabling Laravel escalations');
        }
        $uuid = $this->ids->publicRequestUuid($delivery->workspaceId, $delivery->requestId);
        if ($uuid === null) {
            throw new DomainException('Escalation request has no public ULID');
        }
        $this->events->dispatch(new ApprovalEscalationDue(
            $delivery->workspaceId, $uuid, $delivery->stageKey,
            $this->key(), $delivery->actionId, $delivery->idempotencyKey, $delivery->dueAt,
        ));
    }
}
