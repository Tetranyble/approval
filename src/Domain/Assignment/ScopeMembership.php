<?php

namespace Tetranyble\Approval\Domain\Assignment;

use DateTimeImmutable;

class ScopeMembership
{
    public function __construct(
        public string $name,
        public string $scopeKey,
        public ?DateTimeImmutable $validFrom = null,
        public ?DateTimeImmutable $validUntil = null,
    ) {
        if (
            trim($name) === '' ||
            trim($scopeKey) === ''
        ) {
            throw new \InvalidArgumentException(
                'Name and scope are required'
            );
        }

        if (
            $validFrom !== null &&
            $validUntil !== null &&
            $validUntil <= $validFrom
        ) {
            throw new \InvalidArgumentException(
                'Membership dates are inconsistent'
            );
        }
    }

    public function matches(
        string $name,
        string $scope,
        DateTimeImmutable $asOf
    ): bool {
        return $this->name === $name
            && (
                $this->scopeKey === $scope ||
                $this->scopeKey === '*'
            )
            && (
                $this->validFrom === null ||
                $this->validFrom <= $asOf
            )
            && (
                $this->validUntil === null ||
                $asOf < $this->validUntil
            );
    }
}
