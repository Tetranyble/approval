<?php

namespace Tetranyble\Approval\Application\Configuration;

use DomainException;
use InvalidArgumentException;

class WorkflowValidator
{
    public function __construct(
        private WorkflowCompiler $compiler
    ) {}

    /**
     * Fail-fast validation.
     *
     * @return list<string>
     */
    public function validate(
        WorkflowDefinition $definition
    ): array {
        try {
            $this->compiler->compile($definition);

            return [];
        } catch (
            InvalidArgumentException|DomainException $e
        ) {
            return [$e->getMessage()];
        }
    }
}
