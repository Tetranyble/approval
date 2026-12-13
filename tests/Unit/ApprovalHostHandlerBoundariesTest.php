<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\DTO\ApprovedBusinessAction;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Business\AbstractApprovedBusinessActionHandler;

class ApprovalHostHandlerBoundariesTest extends TestCase
{
    public function test_handler_rejects_other_workflows_before_business_effect(): void
    {
        $handler = new class extends AbstractApprovedBusinessActionHandler
        {
            public int $executions = 0;

            public function __construct()
            {
                parent::__construct('LOAN');
            }

            protected function executeIdempotently(ApprovedBusinessAction $action): void
            {
                $this->executions++;
            }
        };
        $action = new ApprovedBusinessAction('w1', 'request-1', 'OTHER', 'v1', 'loan', '42', 'idem-1', new DateTimeImmutable);
        try {
            $handler->execute($action);
            self::fail('Wrong workflow must be rejected');
        } catch (LogicException) {
            self::assertSame(0, $handler->executions);
        }
    }
}
