<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;

/**
 * One trusted, idempotent transport publisher (not one call per subscriber).
 * A successful return means the transport durably accepted the event.
 * The host MUST deduplicate on $event->idempotencyKey because delivery is at least once.
 */
interface ApprovalEventPublisher
{
    public function publish(ApprovalOutboxEvent $event): void;
}
