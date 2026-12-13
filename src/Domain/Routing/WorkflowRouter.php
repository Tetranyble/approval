<?php

namespace Tetranyble\Approval\Domain\Routing;

class WorkflowRouter
{
    /**
     * Evaluate pending stages without modifying storage.
     *
     * All proposed transitions start from WAITING.
     *
     * @return list<RoutingTransition>
     */
    public function plan(
        WorkflowGraph $graph,
        RoutingSnapshot $snapshot,
        RoutingFacts $facts,
    ): array {
        $snapshot->assertMatches($graph);

        $states = $snapshot->states;
        $transitions = [];

        foreach ($graph->inDependencyOrder() as $stage) {
            if ($states[$stage->id] !== StageState::WAITING) {
                continue;
            }

            $transition = $this->nextTransition(
                $stage,
                $states,
                $facts
            );

            if ($transition === null) {
                continue;
            }

            // Use the proposed state for downstream
            // routing decisions in this same evaluation.
            $states[$stage->id] = $transition->to;
            $transitions[] = $transition;
        }

        return $transitions;
    }

    /**
     * @param  array<string, StageState>  $states
     */
    private function nextTransition(
        StageDefinition $stage,
        array $states,
        RoutingFacts $facts,
    ): ?RoutingTransition {
        $waiting = false;
        $requiredSkipped = false;
        $approvedParents = 0;

        foreach ($stage->dependencies as $dependency) {
            $state = $states[$dependency->stageId];

            // Rejections are never treated as skipped.
            if (
                $state === StageState::REJECTED ||
                $state === StageState::BLOCKED
            ) {
                return new RoutingTransition(
                    $stage->id,
                    StageState::BLOCKED,
                    "Predecessor {$dependency->stageId} failed"
                );
            }

            if (
                $state === StageState::SKIPPED &&
                ! $dependency->allowSkipped
            ) {
                $requiredSkipped = true;
            } elseif ($state === StageState::APPROVED) {
                $approvedParents++;
            } elseif (
                $state === StageState::ACTIVE ||
                $state === StageState::WAITING
            ) {
                $waiting = true;
            }
        }

        // A required but skipped path cannot continue.
        if ($requiredSkipped) {
            return new RoutingTransition(
                $stage->id,
                StageState::SKIPPED,
                'Required predecessor was skipped'
            );
        }

        // Unresolved prerequisites prevent activation.
        if ($waiting) {
            return null;
        }

        // An optional-path join must still have at
        // least one successful incoming dependency.
        if (
            $stage->dependencies !== [] &&
            $approvedParents === 0
        ) {
            return new RoutingTransition(
                $stage->id,
                StageState::SKIPPED,
                'All permitted predecessor branches were skipped'
            );
        }

        // Evaluate conditional activation.
        if (
            $stage->condition !== null &&
            ! $stage->condition->matches($facts)
        ) {
            return new RoutingTransition(
                $stage->id,
                StageState::SKIPPED,
                'Activation condition was false'
            );
        }

        return new RoutingTransition(
            $stage->id,
            StageState::ACTIVE,
            'Prerequisites and activation condition satisfied'
        );
    }
}
