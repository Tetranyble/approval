<?php

namespace Tetranyble\Approval\Domain\Delegation;

use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;

class DelegationEvaluator
{
    /**
     * Evaluates delegation authority only.
     *
     * General permission checks and separation of
     * duties remain independent responsibilities.
     *
     * @param  list<AuthorityEvidence>  $evidence
     */
    public function assess(
        DelegationMode $mode,
        DelegationContext $context,
        DirectorySnapshot $directory,
        array $evidence,
        string $principalId,
        string $actorId,
    ): DelegationAssessment {
        if ($directory->workspaceId !== $context->workspaceId) {
            throw new \InvalidArgumentException(
                'Directory workspace mismatch'
            );
        }

        $knownEvidence = [];

        foreach ($evidence as $item) {
            if (
                ! $item instanceof AuthorityEvidence ||
                isset($knownEvidence[$item->id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicated delegation evidence'
                );
            }

            $knownEvidence[$item->id] = true;
        }

        // The original principal must own a slot.
        if (! in_array(
            $principalId,
            $context->assignedPrincipalIds,
            true
        )) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'NOT_ASSIGNED'
            );
        }

        // That slot must currently be actionable.
        if (! in_array(
            $principalId,
            $context->actionablePrincipalIds,
            true
        )) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'SLOT_NOT_ACTIONABLE'
            );
        }

        $principal = $directory->find($principalId);
        $actor = $directory->find($actorId);

        if (
            $principal === null ||
            ! $principal->active ||
            $actor === null ||
            ! $actor->active
        ) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'INACTIVE_OR_UNKNOWN_PERSON'
            );
        }

        // One actual person cannot vote twice
        // within the same approval stage.
        if (in_array(
            $actorId,
            array_values(
                $context->recordedActorsByPrincipal
            ),
            true
        )) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'ACTOR_ALREADY_VOTED'
            );
        }

        // Direct approval needs no delegation grant.
        if ($principalId === $actorId) {
            return DelegationAssessment::permitDirect(
                $principalId
            );
        }

        // Delegation explicitly prohibited.
        if ($mode === DelegationMode::DISABLED) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'DELEGATION_DISABLED'
            );
        }

        // Conservative v1 rule: no participant may
        // exercise another participant's voting slot.
        if (in_array(
            $actorId,
            $context->assignedPrincipalIds,
            true
        )) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'ACTOR_HAS_OWN_SLOT'
            );
        }

        $matching = [];

        foreach ($evidence as $item) {
            if ($item->appliesTo(
                $context,
                $mode,
                $principalId,
                $actorId
            )) {
                $matching[] = $item;
            }
        }

        if ($matching === []) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'NO_VALID_AUTHORITY'
            );
        }

        // Conflicting effective grants fail closed.
        if (count($matching) > 1) {
            return DelegationAssessment::deny(
                $principalId,
                $actorId,
                'AMBIGUOUS_AUTHORITY'
            );
        }

        return DelegationAssessment::permitDelegated(
            $principalId,
            $actorId,
            $matching[0]
        );
    }
}
