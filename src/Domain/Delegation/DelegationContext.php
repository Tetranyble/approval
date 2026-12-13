<?php

namespace Tetranyble\Approval\Domain\Delegation;

use DateTimeImmutable;

class DelegationContext
{
    /**
     * @param  list<string>  $assignedPrincipalIds
     * @param  list<string>  $actionablePrincipalIds
     * @param  array<string|int,string>  $recordedActorsByPrincipal
     */
    public function __construct(
        public string $workspaceId,
        public string $scopeKey,
        public string $workflowKey,
        public string $stageKey,
        public string $stageInstanceId,
        public DateTimeImmutable $asOf,
        public array $assignedPrincipalIds,
        public array $actionablePrincipalIds,
        public array $recordedActorsByPrincipal,
    ) {
        foreach ([
            $workspaceId,
            $scopeKey,
            $workflowKey,
            $stageKey,
            $stageInstanceId,
        ] as $name) {
            if (trim($name) === '') {
                throw new \InvalidArgumentException(
                    'Delegation context has a blank identifier'
                );
            }
        }

        if (
            $assignedPrincipalIds === [] ||
            ! array_is_list($assignedPrincipalIds) ||
            ! array_is_list($actionablePrincipalIds)
        ) {
            throw new \InvalidArgumentException(
                'Invalid principal lists'
            );
        }

        $assigned = [];

        foreach ($assignedPrincipalIds as $id) {
            if (
                ! is_string($id) ||
                trim($id) === '' ||
                isset($assigned[$id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicate assigned principal'
                );
            }

            $assigned[$id] = true;
        }

        $actionable = [];

        foreach ($actionablePrincipalIds as $id) {
            if (
                ! is_string($id) ||
                ! isset($assigned[$id]) ||
                isset($actionable[$id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid actionable principal'
                );
            }

            $actionable[$id] = true;
        }

        $actors = [];

        foreach ($recordedActorsByPrincipal as $principal => $actor) {
            if (
                (! is_string($principal) && ! is_int($principal)) ||
                ! isset($assigned[$principal]) ||
                isset($actionable[$principal]) ||
                ! is_string($actor) ||
                trim($actor) === '' ||
                isset($actors[$actor])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid recorded decision actor mapping'
                );
            }

            $actors[$actor] = true;
        }
    }
}
