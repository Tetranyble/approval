<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Port\Out\ApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;

class ApplicationTestRuntimeProvider implements ApprovalRuntimeProvider
{
    public function submission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData
    {
        return new SubmissionData('maker', new RoutingFacts([]));
    }

    public function stage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
    {
        return new StageData(
            'branch:ikeja',
            new DirectorySnapshot($identity->workspaceId, [
                new Person('maker', $identity->workspaceId, true),
                new Person('requester', $identity->workspaceId, true),
                new Person('alice', $identity->workspaceId, true),
                new Person('bob', $identity->workspaceId, true),
                new Person('compliance', $identity->workspaceId, true),
                new Person('risk', $identity->workspaceId, true),
            ]),
            new AutomationFacts([])
        );
    }
}
