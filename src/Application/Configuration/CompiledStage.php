<?php

namespace Tetranyble\Approval\Application\Configuration;

use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Authorization\AuthorizationPolicy;
use Tetranyble\Approval\Domain\Coordination\CoordinationMode;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Domain\Request\RevisionPolicy;
use Tetranyble\Approval\Domain\Timeout\TimeoutPolicy;

class CompiledStage
{
    public function __construct(
        public string $key,

        public AuthorizationPolicy $authorization,

        public ?DecisionRule $decision,

        public ?AssignmentConfig $assignment,

        public ?CoordinationMode $coordination,

        public array $rejection,

        public TimeoutPolicy $timeout,

        public DelegationMode $delegation,

        public array $sod,

        public array $voterWeights,

        public ?string $reviewHandler,

        public bool $requesterAutoSign = false,

        public RevisionPolicy $revisionPolicy = RevisionPolicy::DISABLED,

        public bool $allowDefer = false,

        public bool $allowCancel = true,

        public bool $allowAbstain = true,

        public bool $requireRejectionReason = false,
    ) {}
}
