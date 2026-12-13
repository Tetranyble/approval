<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Application\DTO\TimeoutDelivery;

/** Host implementation resolves current recipients and uses a provider-supported idempotency key. */
interface TimeoutReminderSender
{
    public function send(TimeoutDelivery $delivery): void;
}
