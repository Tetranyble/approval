<?php

namespace Tetranyble\Approval\Application\Configuration;

use DomainException;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicyType;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestSnapshot;
use Tetranyble\Approval\Domain\Routing\StageState;

class ApprovalRequestReconstitutor
{
    public function restore(
        CompiledWorkflow $workflow,
        ApprovalRequestSnapshot $snapshot,
    ): ApprovalRequest {
        $definition = $workflow->definition;
        $identity = $snapshot->identity;

        if (
            $identity->workspaceId !==
            $definition->workspaceId ||

            $identity->workflowKey !==
            $definition->workflowKey ||

            $identity->workflowVersionId !==
            $definition->versionId ||

            ! hash_equals(
                $definition->contentHash,
                $snapshot->workflowContentHash
            )
        ) {
            throw new DomainException(
                'Stored approval request does not match '
                .'published workflow version and hash'
            );
        }

        // Validate every committed exception against the pinned published stage.
        // Historical facts hashes remain immutable; no current business facts are
        // re-read here. Fresh fact consistency is checked on subsequent commands.
        foreach ($snapshot->exceptionReviews as $review) {
            $stage = $workflow->stage($review->stageKey);
            if ($stage->authorization->ruleKey !== $review->ruleKey ||
                $stage->authorization->ruleVersion !== $review->ruleVersion ||
                $stage->reviewHandler !== $review->handlerKey) {
                throw new DomainException('Stored exception review disagrees with published rule or handler');
            }
            if ($review->decision === ExceptionReviewDecision::DENY &&
                $snapshot->stageStates[$review->stageKey] === StageState::APPROVED) {
                throw new DomainException('Denied exception review cannot authorize a stage');
            }
            if ($review->decision === ExceptionReviewDecision::DENY &&
                $snapshot->stageStates[$review->stageKey] === StageState::ACTIVE) {
                throw new DomainException('A denied exception review cannot remain active');
            }
        }

        $timeouts = [];
        $modes = [];
        $vetoReviewers = [];

        foreach ($workflow->stages() as $key => $stage) {
            $timeouts[$key] = $stage->timeout;
            $modes[$key] = $stage->authorization->mode;
            foreach ($stage->rejection as $policy) {
                if ($policy->type === RejectionPolicyType::VETO) {
                    $vetoReviewers[$key] = array_values(array_unique([
                        ...($vetoReviewers[$key] ?? []), ...$policy->vetoReviewerIds,
                    ]));
                }
            }
        }

        return ApprovalRequest::restore(
            snapshot: $snapshot,
            graph: $workflow->graph,
            timeoutPoliciesByStage: $timeouts,
            authorizationModesByStage: $modes,
            vetoReviewersByStage: $vetoReviewers,
        );
    }
}
