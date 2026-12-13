<?php

namespace Tetranyble\Approval\Application\Services;

use DomainException;
use Tetranyble\Approval\Application\Commands\ResubmitApproval;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectApplication;
use Tetranyble\Approval\Application\Port\Out\ApprovalAccessGuard;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalCommandReceiptRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalSubjectLookup;

readonly class ApprovalSubjectApplicationService implements ApprovalSubjectApplication
{
    public function __construct(
        private ApprovalSubjectLookup $lookup,
        private ApprovalQueries $queries,
        private ApprovalReadAccessGuard $readAccess,
        private ApprovalAccessGuard $access,
        private ApprovalCommandReceiptRepository $receipts,
        private ApprovalPublicIdRepository $publicIds,
        private ApprovalRevisionApplication $revisions,
    ) {}

    public function resubmit(ApprovalSubject $subject, string $actorId, string $commandKey): ApprovalOperationResult
    {
        $submission = new SubmitApproval(
            $subject->approvalWorkspaceId(), $subject->approvalWorkflowKey(),
            $subject->approvalSubjectType(), $subject->approvalSubjectId(), $actorId, $commandKey,
        );
        $this->access->assertCanSubmit($submission);
        $this->readAccess->assertCanList($submission->workspaceId, $actorId);

        // Check receipts first: after success, the latest attempt is the successor.
        $predecessor = $this->receiptPredecessor($submission);
        if ($predecessor === null) {
            // Search across workflow keys so reclassification cannot hide an older attempt.
            $predecessor = $this->lookup->requestIds(
                $submission->workspaceId, $submission->subjectType, $submission->subjectId, null, 1,
            )[0] ?? null;
            // A concurrent retry may have committed while the latest attempt was being read.
            $predecessor = $this->receiptPredecessor($submission) ?? $predecessor;
        }
        if ($predecessor === null) {
            throw new DomainException('No approval attempt is available for resubmission');
        }
        $view = $this->queries->find($submission->workspaceId, $predecessor, $actorId);
        $this->assertSubject($submission, $view);

        // The engine rechecks requester, status, policy, receipt and predecessor uniqueness under lock.
        return $this->revisions->resubmit(new ResubmitApproval(
            $submission->workspaceId, $predecessor, $actorId, $commandKey,
        ));
    }

    private function receiptPredecessor(SubmitApproval $submission): ?string
    {
        $receipt = $this->receipts->find($submission->workspaceId, $submission->commandKey);
        if ($receipt === null) {
            return null;
        }
        if ($receipt->workspaceId !== $submission->workspaceId || $receipt->commandKey !== $submission->commandKey) {
            throw new DomainException('Idempotency key was reused for a different command');
        }
        $view = $this->queries->find($submission->workspaceId, $receipt->resultRequestId, $submission->actorId);
        $this->assertSubject($submission, $view);
        $reference = $view['predecessor_uuid'] ?? null;
        $id = is_string($reference) ? $this->publicIds->internalRequestId($submission->workspaceId, $reference) : null;
        if ($id === null) {
            throw new DomainException('Idempotency key was reused for a different command');
        }

        // A receipt belonging to another operation will be rejected by the engine fingerprint.
        return $id;
    }

    private function assertSubject(SubmitApproval $submission, ?array $view): void
    {
        if ($view === null || $view['workspace_id'] !== $submission->workspaceId ||
            $view['subject_type'] !== $submission->subjectType ||
            $view['subject_id'] !== $submission->subjectId ||
            $view['workflow_key'] !== $submission->workflowKey) {
            throw new DomainException('Approval attempt does not match the subject and workflow');
        }
    }
}
