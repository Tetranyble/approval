<?php

namespace Tetranyble\Approval\Domain\Rejection;

interface CustomRejectionPolicy extends RejectionPolicy
{
    public function key(): string;
}
