<?php

namespace Tetranyble\Approval\Domain\Assignment;

class AssignmentConfig
{
    private function __construct(
        public AssignmentStrategy $strategy,
        public array $userIds = [],
        public ?string $selector = null,
        public ?int $level = null,
    ) {}

    public static function users(array $ids): self
    {
        if ($ids === [] || ! array_is_list($ids)) {
            throw new \InvalidArgumentException(
                'A USER assignment needs an ordered list'
            );
        }

        $seen = [];

        foreach ($ids as $id) {
            if (
                ! is_string($id) ||
                trim($id) === '' ||
                isset($seen[$id])
            ) {
                throw new \InvalidArgumentException(
                    'Invalid or duplicate user ID'
                );
            }

            $seen[$id] = true;
        }

        return new self(
            AssignmentStrategy::USER,
            userIds: $ids
        );
    }

    public static function role(string $role): self
    {
        return new self(
            AssignmentStrategy::ROLE,
            selector: self::name($role)
        );
    }

    public static function group(string $group): self
    {
        return new self(
            AssignmentStrategy::GROUP,
            selector: self::name($group)
        );
    }

    public static function managerAtLevel(int $level): self
    {
        if ($level < 1 || $level > 32) {
            throw new \InvalidArgumentException(
                'Manager level must be between 1 and 32'
            );
        }

        return new self(
            AssignmentStrategy::HIERARCHY,
            level: $level
        );
    }

    public static function dynamic(
        string $resolverKey
    ): self {
        return new self(
            AssignmentStrategy::DYNAMIC,
            selector: self::name($resolverKey)
        );
    }

    private static function name(string $value): string
    {
        if (trim($value) === '') {
            throw new \InvalidArgumentException(
                'Assignment selector cannot be empty'
            );
        }

        return $value;
    }
}
