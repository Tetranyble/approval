<?php

namespace Tetranyble\Approval\Domain\Coordination;

use Tetranyble\Approval\Domain\Decision\Vote;

class CoordinationContext
{
    /**
     * @param  list<string>  $orderedApproverIds
     * @param  array<string, Vote>  $votes
     */
    public function __construct(
        public bool $stageIsActive,
        public array $orderedApproverIds,
        public array $votes,
    ) {
        if (
            $orderedApproverIds === [] ||
            ! array_is_list($orderedApproverIds)
        ) {
            throw new \InvalidArgumentException(
                'Approvers must be a nonempty ordered list'
            );
        }

        $eligible = [];

        foreach ($orderedApproverIds as $id) {
            if (
                ! is_string($id) ||
                trim($id) === '' ||
                isset($eligible[$id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicated approver'
                );
            }

            $eligible[$id] = true;
        }

        foreach ($votes as $id => $vote) {
            if (
                ! isset($eligible[$id]) ||
                ! $vote instanceof Vote
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or ineligible vote'
                );
            }
        }
    }
}
