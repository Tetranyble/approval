<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Tetranyble\Approval\Application\Port\Out\ApprovalPermissionAuthorizer;

/**
 * Optional HTTP-only host adapter. Host MUST define every Gate ability and
 * verify workspace membership inside that Gate. Missing abilities deny.
 *
 * Background/system commands must bind a separate authoritative permission
 * implementation; they must not impersonate an HTTP actor.
 */
class LaravelGateApprovalPermissionAuthorizer implements ApprovalPermissionAuthorizer
{
    public function allows(
        string $actorId,
        string $workspaceId,
        string $ability,
        array $context = [],
    ): bool {
        $actor = Auth::user();
        if (
            ! $actor instanceof Authenticatable ||
            trim($actorId) === '' ||
            trim($workspaceId) === '' ||
            (string) $actor->getAuthIdentifier() !== $actorId
        ) {
            return false;
        }

        // Every policy MUST validate workspace membership, not just ability.
        return Gate::forUser($actor)->allows($ability, [$workspaceId, $context]);
    }
}
