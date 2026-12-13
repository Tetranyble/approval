<?php

namespace Tetranyble\Approval\Application\Commands;

use InvalidArgumentException;
use Tetranyble\Approval\Domain\Rejection\VetoReview;

readonly class RecordApprovalVeto
{
    public function __construct(
        public string $workspaceId,
        public string $requestId,
        public string $stageKey,
        public string $actorId,
        public VetoReview $decision,
        public string $commandKey,
        public ?string $reasonCode = null,
    ) {
        foreach ([$workspaceId, $requestId, $stageKey, $actorId, $commandKey] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Veto command identity required');
            }
        }
        if ($reasonCode !== null && ! preg_match('/^[A-Z][A-Z0-9_]{0,79}$/D', $reasonCode)) {
            throw new InvalidArgumentException('Invalid veto reason code');
        }
        if ($decision === VetoReview::VETOED && $reasonCode === null) {
            throw new InvalidArgumentException('A veto requires an explicit reason code');
        }
    }
}
