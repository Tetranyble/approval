<?php

namespace Tetranyble\Approval\Domain\Routing;

class WorkflowGraph
{
    /** @var array<string, StageDefinition> */
    private array $stagesById;

    /** @var list<StageDefinition> */
    private array $topologicalOrder;

    /**
     * @param  list<StageDefinition>  $stages
     */
    public function __construct(array $stages)
    {
        if ($stages === []) {
            throw new \InvalidArgumentException(
                'Workflow needs at least one stage'
            );
        }

        $byId = [];

        foreach ($stages as $stage) {
            if (! $stage instanceof StageDefinition) {
                throw new \InvalidArgumentException(
                    'Invalid workflow stage'
                );
            }

            if (isset($byId[$stage->id])) {
                throw new \InvalidArgumentException(
                    "Duplicate stage: {$stage->id}"
                );
            }

            $byId[$stage->id] = $stage;
        }

        // Validate references and duplicates.
        foreach ($byId as $stage) {
            $seen = [];

            foreach ($stage->dependencies as $dependency) {
                if (! isset($byId[$dependency->stageId])) {
                    throw new \InvalidArgumentException(
                        'Unknown prerequisite '
                        ."{$dependency->stageId} "
                        ."for {$stage->id}"
                    );
                }

                if (isset($seen[$dependency->stageId])) {
                    throw new \InvalidArgumentException(
                        'Duplicate prerequisite '
                        ."{$dependency->stageId} "
                        ."for {$stage->id}"
                    );
                }

                $seen[$dependency->stageId] = true;
            }
        }

        // Depth-first topological sorting.
        $mark = [];
        $ordered = [];

        $visit = function (string $id) use (
            &$visit,
            &$mark,
            &$ordered,
            $byId
        ): void {
            $state = $mark[$id] ?? 0;

            if ($state === 1) {
                throw new \InvalidArgumentException(
                    "Cyclic workflow at {$id}"
                );
            }

            if ($state === 2) {
                return;
            }

            $mark[$id] = 1;

            foreach (
                $byId[$id]->dependencies as $dependency
            ) {
                $visit($dependency->stageId);
            }

            $mark[$id] = 2;
            $ordered[] = $byId[$id];
        };

        foreach (array_keys($byId) as $id) {
            $visit($id);
        }

        $this->stagesById = $byId;
        $this->topologicalOrder = $ordered;
    }

    /** @return list<string> */
    public function stageIds(): array
    {
        return array_keys($this->stagesById);
    }

    /** @return list<StageDefinition> */
    public function inDependencyOrder(): array
    {
        return $this->topologicalOrder;
    }
}
