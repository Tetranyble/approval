<?php

namespace Tetranyble\Approval\Domain\Routing;

class RoutingSnapshot
{
    /**
     * @param  array<string, StageState>  $states
     */
    public function __construct(
        public array $states
    ) {
        foreach ($states as $id => $state) {
            if (
                ! is_string($id) ||
                trim($id) === '' ||
                ! $state instanceof StageState
            ) {
                throw new InvalidArgumentException(
                    'Invalid routing snapshot'
                );
            }
        }
    }

    public function assertMatches(
        WorkflowGraph $graph
    ): void {
        $expected = $graph->stageIds();

        if (count($this->states) !== count($expected)) {
            throw new \InvalidArgumentException(
                'Snapshot and workflow stages differ'
            );
        }

        foreach ($expected as $id) {
            if (! array_key_exists($id, $this->states)) {
                throw new \InvalidArgumentException(
                    "Missing stage state: {$id}"
                );
            }
        }
    }
}
