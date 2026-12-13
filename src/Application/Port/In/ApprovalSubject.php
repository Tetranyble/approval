<?php

namespace Tetranyble\Approval\Application\Port\In;

/** Stable, workspace-scoped identity of a host business aggregate. */
interface ApprovalSubject
{
    public function approvalWorkspaceId(): string;

    public function approvalSubjectType(): string;

    /** Internal host entity key; this is not a public approval UUID. */
    public function approvalSubjectId(): string;

    public function approvalWorkflowKey(): string;
}
