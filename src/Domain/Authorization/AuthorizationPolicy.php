<?php

namespace Tetranyble\Approval\Domain\Authorization;

class AuthorizationPolicy
{
    private function __construct(
        public AuthorizationMode $mode,
        public ?string $ruleKey = null,
        public ?int $ruleVersion = null,
    ) {}

    public static function manual(): self
    {
        return new self(AuthorizationMode::MANUAL);
    }

    public static function ruleBased(
        string $key,
        int $version
    ): self {
        self::validateRuleReference($key, $version);

        return new self(
            AuthorizationMode::RULE_BASED,
            $key,
            $version
        );
    }

    public static function hybrid(
        string $key,
        int $version
    ): self {
        self::validateRuleReference($key, $version);

        return new self(
            AuthorizationMode::HYBRID,
            $key,
            $version
        );
    }

    private static function validateRuleReference(
        string $key,
        int $version
    ): void {
        if (
            ! preg_match(
                '/^[A-Z][A-Z0-9_]{0,79}$/D',
                $key
            ) ||
            $version < 1
        ) {
            throw new \InvalidArgumentException(
                'Invalid automation rule reference'
            );
        }
    }
}
