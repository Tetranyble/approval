<?php

namespace Tetranyble\Approval\Application\Services;

use Closure;
use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ProvidesApprovalActors;
use Tetranyble\Approval\Application\Port\In\ProvidesApprovalSignatureData;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

/** Opt-in runtime template for hosts using the optional subject contracts. */
abstract class AbstractSubjectApprovalRuntimeProvider implements ApprovalRuntimeProvider
{
    final public function submission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData
    {
        return $this->withinWorkspace($command->workspaceId, function () use ($command, $at): SubmissionData {
            $subject = $this->resolve($command->workspaceId, $command->subjectType, $command->subjectId, $command->workflowKey);
            $data = $this->buildSubmission($subject, $command, $at);
            if ($subject instanceof ProvidesApprovalSignatureData) {
                $data->signatureFingerprint = ApprovalSignatureFingerprint::hash($subject->approvalSignatureData());
            }

            return $data;
        });
    }

    final public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
    {
        if (trim($stageKey) === '') {
            throw new \InvalidArgumentException('Stage key is required');
        }

        return $this->withinWorkspace($identity->workspaceId, function () use ($identity, $stageKey, $at): StageData {
            $subject = $this->resolve($identity->workspaceId, $identity->subjectType, $identity->subjectId, $identity->workflowKey);
            $data = $this->buildStage($subject, $identity, $stageKey, $at);
            if ($data->directory->workspaceId !== $identity->workspaceId) {
                throw new DomainException('Runtime directory is scoped to another workspace');
            }
            if ($subject instanceof ProvidesApprovalActors) {
                $selected = [];
                foreach ($subject->approvalSelectedActors() as $position => $actor) {
                    if (! is_string($position) || trim($position) === '') {
                        throw new DomainException('Invalid subject-selected position');
                    }
                    $selected[$position] = HostReference::normalize($actor);
                }
                $data->selectedActors = $selected;
            }
            if ($subject instanceof ProvidesApprovalSignatureData) {
                $data->signatureFingerprint = ApprovalSignatureFingerprint::hash($subject->approvalSignatureData());
            }

            return $data;
        });
    }

    /**
     * Hosts may establish a trusted tenant context for background runtime calls.
     * Restore the previous context in finally; never switch an authenticated
     * request to a different workspace. The default uses the existing context.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    protected function withinWorkspace(string $workspaceId, Closure $operation): mixed
    {
        return $operation();
    }

    private function resolve(string $workspaceId, string $type, string $id, string $workflowKey): ApprovalSubject
    {
        $subject = $this->loadSubject($workspaceId, $type, $id);
        if ($subject === null || $subject->approvalWorkspaceId() !== $workspaceId ||
            $subject->approvalSubjectType() !== $type || $subject->approvalSubjectId() !== $id ||
            $subject->approvalWorkflowKey() !== $workflowKey) {
            throw new DomainException('Approval subject is unavailable in this workspace or workflow');
        }

        return $subject;
    }

    /** Reload persisted facts using a host-owned type registry and workspace scope; never instantiate input class names. */
    abstract protected function loadSubject(string $workspaceId, string $subjectType, string $subjectId): ?ApprovalSubject;

    abstract protected function buildSubmission(ApprovalSubject $subject, SubmitApproval $command, DateTimeImmutable $at): SubmissionData;

    abstract protected function buildStage(ApprovalSubject $subject, ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData;
}
