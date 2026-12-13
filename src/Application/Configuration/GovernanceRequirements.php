<?php

namespace Tetranyble\Approval\Application\Configuration;

use InvalidArgumentException;

/**
 * For example, a financial institution can require:
 * $governance = new GovernanceRequirements(
 * humanAtEveryLeaf: true,
 *
 * mandatoryHumanSod: [
 * 'NO_SELF_APPROVAL',
 * 'MAKER_CHECKER',
 * ],
 * );
 */
class GovernanceRequirements
{
    /**
     * @param  list<string>  $mandatoryHumanSod
     */
    public function __construct(
        public bool $humanAtEveryLeaf = false,
        public array $mandatoryHumanSod = [],
    ) {
        foreach ($mandatoryHumanSod as $name) {
            if (! in_array($name, [
                'NO_SELF_APPROVAL',
                'MAKER_CHECKER',
            ], true)) {
                throw new InvalidArgumentException(
                    'Unsupported mandatory SoD requirement'
                );
            }
        }

        if (
            count($mandatoryHumanSod) !==
            count(array_unique($mandatoryHumanSod))
        ) {
            throw new InvalidArgumentException(
                'Duplicate mandatory SoD requirement'
            );
        }
    }
}
