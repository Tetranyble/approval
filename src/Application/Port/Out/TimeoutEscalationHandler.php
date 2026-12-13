<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Application\DTO\TimeoutDelivery;

/** Host registers allowlisted handlers; they must be idempotent and separately authorized. */
interface TimeoutEscalationHandler
{
    public function key(): string;

    public function handle(TimeoutDelivery $delivery): void;
}
