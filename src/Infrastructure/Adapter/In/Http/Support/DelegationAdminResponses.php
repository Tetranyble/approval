<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support;

use DomainException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Tetranyble\Approval\Application\DTO\DelegationGrantRecord;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\DelegationGrantResource;

class DelegationAdminResponses
{
    public static function write(callable $operation, int $status = 200): JsonResponse
    {
        try {
            $record = $operation();
            if (! $record instanceof DelegationGrantRecord) {
                throw new \LogicException('Unexpected delegation administration result');
            }

            return (new DelegationGrantResource($record))->response()->setStatusCode($status);
        } catch (DomainException $exception) {
            return response()->json(['error' => ['code' => 'delegation_conflict']], 409);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['error' => ['code' => 'invalid_delegation']], 422);
        }
    }
}
