<?php

namespace Tetranyble\Approval\Domain\Assignment;

class Person
{
    /**
     * @param  list<ScopeMembership>  $roles
     * @param  list<ScopeMembership>  $groups
     */
    public function __construct(
        public string $id,
        public string $workspaceId,
        public bool $active,
        public ?string $managerId = null,
        public array $roles = [],
        public array $groups = [],
    ) {
        if (
            trim($id) === '' ||
            trim($workspaceId) === ''
        ) {
            throw new \InvalidArgumentException(
                'Person and workspace IDs are required'
            );
        }

        foreach ([...$roles, ...$groups] as $membership) {
            if (! $membership instanceof ScopeMembership) {
                throw new \InvalidArgumentException(
                    'Invalid membership record'
                );
            }
        }
    }
}
