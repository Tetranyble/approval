<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Messaging;

use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;

/** Host must implement durable at-least-once transport and consumer deduplication. */
abstract class AbstractApprovalEventPublisher implements ApprovalEventPublisher
{
    public function publish(ApprovalOutboxEvent $event): void
    {
        $this->publishDurably($event);
    }

    /** Must throw unless the broker has durably accepted this event. */
    abstract protected function publishDurably(ApprovalOutboxEvent $event): void;
}
