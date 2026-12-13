<?php

namespace Tetranyble\Approval\Application\Port\Out;

use Tetranyble\Approval\Application\DTO\ApprovedBusinessAction;

/** Host-defined idempotent handler. May be called more than once after a crash or lease expiry. */
interface ApprovedBusinessActionHandler
{
    /** Return the configured workflow key handled by this adapter. */
    public function workflowKey(): string;

    /** Must use $action->idempotencyKey with the downstream system. */
    public function execute(ApprovedBusinessAction $action): void;
}
