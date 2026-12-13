<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Tetranyble\Approval\Application\Identity\HostReference;

readonly class ApprovalSubjectWorkspaceResolver
{
    public function __construct(private ApprovalWorkspaceContext $context) {}

    public function resolve(Model $subject): string
    {
        $mode = $this->context->mode();
        $attribute = config('approval.workspace.attribute', 'workspace_id');
        if (! is_string($attribute) || trim($attribute) === '') {
            throw new LogicException('Approval workspace attribute must be a non-empty string');
        }
        if ($mode === 'legacy') {
            try {
                return HostReference::workspace($subject->getAttribute($attribute));
            } catch (\InvalidArgumentException $exception) {
                throw new LogicException('Persisted approval subject requires a valid workspace attribute', 0, $exception);
            }
        }
        if (! $subject->exists || $subject->getKey() === null || $subject->isDirty($subject->getKeyName())) {
            throw new AuthorizationException('A persisted approval subject with an unchanged identifier is required');
        }
        $active = $this->context->resolve();
        $resolver = config('approval.workspace.subject_resolver');
        if (app()->bound(ApprovalSubjectOwnershipResolver::class)) {
            $resolver = app(ApprovalSubjectOwnershipResolver::class);
        } elseif (is_string($resolver) && is_a($resolver, ApprovalSubjectOwnershipResolver::class, true)) {
            $resolver = app($resolver);
        }
        if ($resolver !== null && ! $resolver instanceof ApprovalSubjectOwnershipResolver) {
            throw new LogicException('Invalid approval.workspace.subject_resolver');
        }
        if ($resolver instanceof ApprovalSubjectOwnershipResolver) {
            $owner = HostReference::workspace($resolver->resolve($subject));
        } elseif ($mode === 'single' && ! array_key_exists($attribute, $subject->getAttributes())) {
            // A genuinely single-workspace host need not have a tenant column.
            // Reload to distinguish columnless tables from partially selected models.
            $persisted = $subject->newQuery()->whereKey($subject->getKey())->first();
            if ($persisted === null) {
                throw new AuthorizationException('Approval subject is unavailable');
            }
            $owner = array_key_exists($attribute, $persisted->getAttributes())
                ? HostReference::workspace($persisted->getAttribute($attribute)) : $active;
        } else {
            if ($subject->isDirty($attribute) || ! array_key_exists($attribute, $subject->getAttributes())) {
                throw new AuthorizationException('Approval subject requires a persisted, unchanged workspace attribute or a trusted ownership resolver');
            }
            if (! hash_equals($active, HostReference::workspace($subject->getAttribute($attribute)))) {
                throw new AuthorizationException('Approval subject belongs to another workspace');
            }
            // Use host global scopes and the explicit owner, including for stale model instances.
            $persisted = $subject->newQuery()->whereKey($subject->getKey())->where($attribute, $active)->first();
            if ($persisted === null || ! array_key_exists($attribute, $persisted->getAttributes())) {
                throw new AuthorizationException('Approval subject is unavailable in the active workspace');
            }
            $owner = HostReference::workspace($persisted->getAttribute($attribute));
            if (! hash_equals($owner, HostReference::workspace($subject->getAttribute($attribute)))) {
                throw new AuthorizationException('Approval subject workspace has changed; reload the subject');
            }
        }
        if (! hash_equals($active, $owner)) {
            throw new AuthorizationException('Approval subject belongs to another workspace');
        }

        return $owner;
    }
}
