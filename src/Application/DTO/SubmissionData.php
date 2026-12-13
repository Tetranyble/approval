<?php

namespace Tetranyble\Approval\Application\DTO;

use Tetranyble\Approval\Domain\Routing\RoutingFacts;

class SubmissionData
{
    public function __construct(
        public string $makerId,
        public RoutingFacts $routingFacts,
        public ?string $signatureFingerprint = null,
    ) {
        if (trim($makerId) === '') {
            throw new \InvalidArgumentException('Trusted maker ID is required');
        }
    }
}
