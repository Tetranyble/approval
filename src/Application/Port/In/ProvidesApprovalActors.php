<?php

namespace Tetranyble\Approval\Application\Port\In;

/** Subject-owned selections for REQUEST positions, not managed assignments. */
interface ProvidesApprovalActors
{
    /** @return array<string, string|int> */
    public function approvalSelectedActors(): array;
}
