<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;

readonly class WorkflowVersionRecord
{
    /** @param array<string,mixed> $definition */
    public function __construct(
        public string $uuid,
        public string $workspaceId,
        public string $workflowKey,
        public string $versionId,
        public array $definition,
        public string $contentHash,
        public DateTimeImmutable $publishedAt,
        public bool $isCurrent,
    ) {}
}
