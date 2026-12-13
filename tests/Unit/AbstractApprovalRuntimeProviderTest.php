<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\StageData;
use Tetranyble\Approval\Application\DTO\SubmissionData;
use Tetranyble\Approval\Application\Services\AbstractApprovalRuntimeProvider;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;

class AbstractApprovalRuntimeProviderTest extends TestCase
{
    public function test_validates_authoritative_subject_workspace(): void
    {
        $provider = new class extends AbstractApprovalRuntimeProvider
        {
            protected function subjectWorkspaceId(string $subjectType, string $subjectId): string
            {
                return 'w1';
            }

            protected function buildSubmission(SubmitApproval $command, DateTimeImmutable $at): SubmissionData
            {
                return new SubmissionData('maker', new RoutingFacts([]));
            }

            protected function buildStage(ApprovalRequestIdentity $identity, string $stageKey, DateTimeImmutable $at): StageData
            {
                return new StageData('scope', new DirectorySnapshot('w1', []), new AutomationFacts([]));
            }
        };
        $good = new SubmitApproval('w1', 'LOAN', 'loan', '42', 'actor', 'cmd-1');
        self::assertSame('maker', $provider->submission($good, new DateTimeImmutable)->makerId);
        self::assertSame('scope', $provider->stage(new ApprovalRequestIdentity(
            'req', 'w1', 'LOAN', 'v1', 'loan', '42', 'actor', 'maker'
        ), 'RISK', new DateTimeImmutable)->scopeKey);

        $this->expectException(DomainException::class);
        $provider->submission(new SubmitApproval('w2', 'LOAN', 'loan', '42', 'actor', 'cmd-2'), new DateTimeImmutable);
    }
}
