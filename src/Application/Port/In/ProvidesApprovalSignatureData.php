<?php

namespace Tetranyble\Approval\Application\Port\In;

/** Authoritative persisted values whose changes invalidate retained signatures. */
interface ProvidesApprovalSignatureData
{
    /** @return array<string, mixed> */
    public function approvalSignatureData(): array;
}
