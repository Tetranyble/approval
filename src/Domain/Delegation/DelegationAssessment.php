<?php

namespace Tetranyble\Approval\Domain\Delegation;

class DelegationAssessment
{
    private function __construct(
        public bool $permitted,
        public string $reasonCode,
        public string $principalId,
        public string $actorId,
        public ?string $authorityEvidenceId,
        public ?DelegationMode $authoritySource,
    ) {}

    public static function permitDirect(
        string $principalId
    ): self {
        return new self(
            true,
            'DIRECT',
            $principalId,
            $principalId,
            null,
            null
        );
    }

    public static function permitDelegated(
        string $principalId,
        string $actorId,
        AuthorityEvidence $evidence,
    ): self {
        return new self(
            true,
            'DELEGATED',
            $principalId,
            $actorId,
            $evidence->id,
            $evidence->source
        );
    }

    public static function deny(
        string $principalId,
        string $actorId,
        string $reason
    ): self {
        return new self(
            false,
            $reason,
            $principalId,
            $actorId,
            null,
            null
        );
    }
}
