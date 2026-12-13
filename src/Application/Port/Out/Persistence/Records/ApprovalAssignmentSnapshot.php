<?php

namespace Tetranyble\Approval\Application\Port\Out\Persistence\Records;

use DateTimeImmutable;
use InvalidArgumentException;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;

class ApprovalAssignmentSnapshot
{
    /** @param non-empty-list<ApprovalSlot> $slots */
    public function __construct(
        public string $requestId,
        public string $stageKey,
        public string $workspaceId,
        public string $workflowVersionId,
        public string $scopeKey,
        public AssignmentStrategy $strategy,
        public DateTimeImmutable $resolvedAt,
        public bool $businessOrdered,
        public string $provenanceHash,
        public array $slots,
        /** @var array<string,string> */
        public array $positionActors = [],
    ) {
        foreach ([
            $requestId,
            $stageKey,
            $workspaceId,
            $workflowVersionId,
            $scopeKey,
        ] as $id) {
            if (trim($id) === '') {
                throw new InvalidArgumentException(
                    'Assignment identity missing'
                );
            }
        }

        if (! preg_match(
            '/^[0-9a-f]{64}$/D',
            $provenanceHash
        )) {
            throw new InvalidArgumentException(
                'Invalid assignment provenance hash'
            );
        }

        if ($slots === [] || ! array_is_list($slots)) {
            throw new InvalidArgumentException(
                'Assignment requires frozen eligible slots'
            );
        }

        $seen = [];

        foreach ($slots as $ordinal => $slot) {
            if (
                ! $slot instanceof ApprovalSlot ||
                $slot->ordinal !== $ordinal ||
                isset($seen[$slot->principalId])
            ) {
                throw new InvalidArgumentException(
                    'Duplicate or unordered assignment slot'
                );
            }

            $seen[$slot->principalId] = true;
        }
        if ($strategy === AssignmentStrategy::CONFIGURED) {
            if ($positionActors === []) {
                throw new InvalidArgumentException('Configured assignment requires frozen positions');
            }
            foreach ($positionActors as $position => $actor) {
                if (! is_string($position) || ! is_string($actor) || ! isset($seen[$actor])) {
                    throw new InvalidArgumentException('Frozen position references an unknown slot');
                }
            }
            if (count(array_unique($positionActors, SORT_STRING)) !== count($slots)) {
                throw new InvalidArgumentException('Frozen positions do not cover all slots');
            }
        } elseif ($positionActors !== []) {
            throw new InvalidArgumentException('Unexpected frozen positions');
        }
    }
}
