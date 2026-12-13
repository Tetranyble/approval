<?php

namespace Tetranyble\Approval\Domain\Assignment;

use DateTimeImmutable;

class AssignmentContext
{
    public function __construct(
        public string $workspaceId,
        public string $scopeKey,
        public string $requesterId,
        public DateTimeImmutable $asOf,
        public ?string $subjectOwnerId = null,
        /** @var array<string,string> */
        public array $positionActors = [],
    ) {
        if (
            trim($workspaceId) === '' ||
            trim($scopeKey) === '' ||
            trim($requesterId) === ''
        ) {
            throw new \InvalidArgumentException(
                'Assignment context is incomplete'
            );
        }
    }
}
