<?php

namespace Tetranyble\Approval\Application\Services;

use Tetranyble\Approval\Domain\Authorization\AutomationFacts;

readonly class ExceptionReviewFingerprint
{
    public static function hash(AutomationFacts $facts): string
    {
        $values = $facts->all();
        ksort($values, SORT_STRING);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
