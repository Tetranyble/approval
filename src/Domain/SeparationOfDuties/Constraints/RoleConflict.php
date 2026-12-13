<?php

namespace Tetranyble\Approval\Domain\SeparationOfDuties\Constraints;

class RoleConflict
{
    public function __construct(
        public string $first,
        public string $second
    ) {
        if (
            trim($first) === '' ||
            trim($second) === '' ||
            $first === $second
        ) {
            throw new \InvalidArgumentException(
                'Two different role names are required'
            );
        }
    }
}
