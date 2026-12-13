<?php

namespace Tetranyble\Approval\Application\Services;

use DateTimeImmutable;
use DomainException;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;

/**
 * Template for trusted business data. Implementations MUST fetch from the host's
 * authoritative database and MUST NOT use unverified HTTP request fields.
 */
abstract class AbstractApprovalRuntimeProvider implements ApprovalRuntimeProvider
{
    public function submission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData
    {
        $this->assertWorkspace(
            $command->workspaceId,
            $command->subjectType,
            $command->subjectId,
        );

        return $this->buildSubmission($command, $at);
    }

    public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
    {
        if (trim($stageKey) === '') {
            throw new \InvalidArgumentException('Stage key is required');
        }

        $this->assertWorkspace($identity->workspaceId, $identity->subjectType, $identity->subjectId);
        $data = $this->buildStage($identity, $stageKey, $at);

        if ($data->directory->workspaceId !== $identity->workspaceId) {
            throw new DomainException('Runtime directory is scoped to another workspace');
        }

        return $data;
    }

    private function assertWorkspace(string $expected, string $type, string $id): void
    {
        $actual = $this->subjectWorkspaceId($type, $id);
        if (trim($actual) === '' || ! hash_equals($expected, $actual)) {
            // Deliberately do not disclose whether the subject exists elsewhere.
            throw new DomainException('Approval subject is unavailable in this workspace');
        }
    }

    /** Must fail when the business subject does not exist. */
    abstract protected function subjectWorkspaceId(string $subjectType, string $subjectId): string;

    abstract protected function buildSubmission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData;

    abstract protected function buildStage(
        ApprovalRequestIdentity $identity,
        string $stageKey,
        DateTimeImmutable $at,
    ): StageData;
}
