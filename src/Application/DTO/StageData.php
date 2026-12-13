<?php

namespace Tetranyble\Approval\Application\DTO;

use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Authorization\AutomationFacts;

class StageData
{
    /** @param array<string, bool> $rejectionFacts */
    public function __construct(
        public string $scopeKey,
        public DirectorySnapshot $directory,
        public AutomationFacts $automationFacts,
        public array $rejectionFacts = [],
        public ?string $subjectOwnerId = null,
        public ?string $signatureFingerprint = null,
        /** @var array<string,string|int> Trusted subject-selected position holders. */
        public array $selectedActors = [],
    ) {
        if (trim($scopeKey) === '') {
            throw new \InvalidArgumentException('Stage scope is required');
        }
        foreach ($rejectionFacts as $key => $value) {
            if (! is_string($key) || trim($key) === '' || ! is_bool($value)) {
                throw new \InvalidArgumentException('Invalid trusted rejection fact');
            }
        }
    }
}
