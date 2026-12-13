<?php

namespace Tetranyble\Approval\Domain\Timeout;

use DateTimeImmutable;
use Tetranyble\Approval\Domain\Routing\StageState;

class TimeoutContext
{
    /**
     * @param  list<string>  $recordedActionIds
     */
    public function __construct(
        public string $stageInstanceId,
        public StageState $stageState,
        public DateTimeImmutable $activatedAt,
        public DateTimeImmutable $asOf,
        public array $recordedActionIds = [],
    ) {
        if (trim($stageInstanceId) === '') {
            throw new \InvalidArgumentException(
                'Stage instance ID is required'
            );
        }

        if ($asOf < $activatedAt) {
            throw new \InvalidArgumentException(
                'Evaluation time predates stage activation'
            );
        }

        if (! array_is_list($recordedActionIds)) {
            throw new \InvalidArgumentException(
                'Recorded action IDs must be a list'
            );
        }

        $seen = [];

        foreach ($recordedActionIds as $id) {
            if (
                ! is_string($id) ||
                $id === '' ||
                isset($seen[$id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicate recorded action ID'
                );
            }

            $seen[$id] = true;
        }
    }
}
