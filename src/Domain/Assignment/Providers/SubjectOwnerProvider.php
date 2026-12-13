<?php

namespace Tetranyble\Approval\Domain\Assignment\Providers;

use DomainException;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\DynamicAssigneeProvider;

class SubjectOwnerProvider implements DynamicAssigneeProvider
{
    public function key(): string
    {
        return 'SUBJECT_OWNER';
    }

    public function resolve(
        AssignmentContext $context,
        DirectorySnapshot $directory
    ): array {
        if (
            $context->subjectOwnerId === null ||
            trim($context->subjectOwnerId) === ''
        ) {
            throw new DomainException(
                'Subject owner has not been loaded '
                .'from trusted business data'
            );
        }

        return [$context->subjectOwnerId];
    }
}
