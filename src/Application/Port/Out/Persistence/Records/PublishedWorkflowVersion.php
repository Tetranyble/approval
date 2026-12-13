<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;

class PublishedWorkflowVersion
{
    public function __construct(
        public WorkflowDefinition $definition,
        public DateTimeImmutable $publishedAt,
    ) {}
}
