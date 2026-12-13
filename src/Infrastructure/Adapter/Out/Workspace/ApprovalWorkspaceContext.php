<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace;

use Illuminate\Auth\Access\AuthorizationException;
use LogicException;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\Out\ApprovalWorkspaceResolver;

/** Stateless boundary: resolve on demand, never retain a tenant between requests or jobs. */
class ApprovalWorkspaceContext
{
    public function mode(): string
    {
        $mode = config('approval.workspace.mode', 'legacy');
        if (! is_string($mode) || ! in_array($mode, ['legacy', 'single', 'multi'], true)) {
            throw new LogicException('Invalid approval.workspace.mode');
        }

        return $mode;
    }

    public function resolve(): string
    {
        $mode = $this->mode();
        if ($mode === 'single') {
            return app(ConfiguredWorkspaceResolver::class)->resolve();
        }
        if ($mode === 'legacy') {
            throw new LogicException('Legacy workspace mode requires explicit workspace resolution');
        }

        $resolver = config('approval.workspace.resolver');
        if (app()->bound(ApprovalWorkspaceResolver::class)) {
            $resolver = app(ApprovalWorkspaceResolver::class);
        } elseif (is_string($resolver) && is_a($resolver, ApprovalWorkspaceResolver::class, true)) {
            $resolver = app($resolver);
        }
        if (! $resolver instanceof ApprovalWorkspaceResolver) {
            throw new LogicException('Multi workspace mode requires an ApprovalWorkspaceResolver');
        }

        try {
            return HostReference::workspace($resolver->resolve());
        } catch (\InvalidArgumentException|\TypeError $exception) {
            throw new AuthorizationException('A valid active approval workspace is required', 0, $exception);
        }
    }

    public function assertMatches(string|int $workspaceId): void
    {
        if ($this->mode() !== 'legacy' && ! hash_equals($this->resolve(), HostReference::workspace($workspaceId))) {
            throw new AuthorizationException('Approval workspace does not match the active workspace');
        }
    }
}
