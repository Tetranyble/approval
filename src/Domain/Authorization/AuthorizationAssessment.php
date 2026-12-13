<?php

namespace Tetranyble\Approval\Domain\Authorization;

class AuthorizationAssessment
{
    public function __construct(
        public AuthorizationOutcome $outcome,
        public string $reasonCode,
        public ?string $ruleKey = null,
        public ?int $ruleVersion = null,
        public ?AutomatedOutcome $automatedOutcome = null,
        public ?string $automationReasonCode = null,
    ) {
        if (! preg_match(
            '/^[A-Z][A-Z0-9_]{0,79}$/D',
            $reasonCode
        )) {
            throw new \InvalidArgumentException(
                'Invalid assessment reason code'
            );
        }

        if (
            ($ruleKey === null) !==
            ($ruleVersion === null)
        ) {
            throw new \InvalidArgumentException(
                'Incomplete rule reference'
            );
        }

        if (
            (
                $automatedOutcome !== null ||
                $automationReasonCode !== null
            ) &&
            $ruleKey === null
        ) {
            throw new \InvalidArgumentException(
                'Missing rule provenance'
            );
        }
    }
}
