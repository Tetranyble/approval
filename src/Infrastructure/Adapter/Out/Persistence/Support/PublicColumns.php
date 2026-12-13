<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\PublicUuid;

/** Query Builder does not fire Uuidable's Eloquent creating hook. */
class PublicColumns
{
    /** @return array{uuid: string, workspace_id: string} */
    public static function forWorkspace(string $workspaceId): array
    {
        if (trim($workspaceId) === '' || mb_strlen($workspaceId) > 191) {
            throw new InvalidArgumentException('Invalid workspace identifier');
        }
        $uuid = (string) str()->ulid();
        PublicUuid::validate($uuid);

        return ['uuid' => $uuid, 'workspace_id' => $workspaceId];
    }
}
