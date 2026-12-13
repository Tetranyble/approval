<?php

namespace Tetranyble\Approval\Application\DTO;

use DateTimeImmutable;

readonly class WorkflowDraftRecord
{
    /** @param array<string,mixed> $definition */
    public function __construct(
        public string $uuid,
        public string $workspaceId,
        public string $workflowKey,
        public string $versionId,
        public array $definition,
        public string $contentHash,
        public int $revision,
        public string $status,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}
}
