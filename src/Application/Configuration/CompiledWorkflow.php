<?php

namespace Tetranyble\Approval\Application\Configuration;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;

class CompiledWorkflow
{
    /**
     * @param  array<string, CompiledStage>  $stages
     */
    public function __construct(
        public WorkflowDefinition $definition,
        public WorkflowGraph $graph,
        private array $stages,
    ) {}

    public function stage(string $key): CompiledStage
    {
        return $this->stages[$key]
            ?? throw new InvalidArgumentException(
                "Unknown compiled stage: {$key}"
            );
    }

    /** @return array<string, CompiledStage> */
    public function stages(): array
    {
        return $this->stages;
    }

    public function submit(
        ApprovalRequestIdentity $identity,
        RoutingFacts $facts,
        DateTimeImmutable $at,
    ): ApprovalRequest {
        if (
            $identity->workspaceId !==
            $this->definition->workspaceId ||

            $identity->workflowKey !==
            $this->definition->workflowKey ||

            $identity->workflowVersionId !==
            $this->definition->versionId
        ) {
            throw new DomainException(
                'Request does not match compiled workflow version'
            );
        }

        $timeouts = [];
        $modes = [];

        foreach ($this->stages as $key => $stage) {
            $timeouts[$key] = $stage->timeout;
            $modes[$key] = $stage->authorization->mode;
        }

        return ApprovalRequest::submit(
            $identity,
            $this->graph,
            $facts,
            $at,
            $timeouts,
            $modes,
            workflowContentHash: $this->definition->contentHash,
        );
    }
}
