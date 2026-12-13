<?php

namespace Tetranyble\Approval\Domain\Assignment;

use InvalidArgumentException;

readonly class SignatoryPosition
{
    public function __construct(public string $key, public string $name, public string $source)
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,79}$/D', $key) || trim($name) === '' || ! in_array($source, ['MANAGED', 'REQUEST'], true)) {
            throw new InvalidArgumentException('Invalid signatory position');
        }
    }
}
