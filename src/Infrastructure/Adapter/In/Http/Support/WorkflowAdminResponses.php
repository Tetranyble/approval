<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support;

use DomainException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Tetranyble\Approval\Application\DTO\WorkflowDraftRecord;
use Tetranyble\Approval\Application\DTO\WorkflowVersionRecord;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\WorkflowDraftResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\WorkflowVersionResource;

class WorkflowAdminResponses
{
    /** Host authorization exceptions intentionally propagate to Laravel's 403 handler. */
    public static function write(callable $operation, int $status = 200): JsonResponse
    {
        try {
            $record = $operation();
            $resource = match (true) {
                $record instanceof WorkflowDraftRecord => new WorkflowDraftResource($record),
                $record instanceof WorkflowVersionRecord => new WorkflowVersionResource($record),
                default => throw new \LogicException('Invalid workflow administration result'),
            };

            return $resource->response()->setStatusCode($status);
        } catch (ConcurrencyConflict $e) {
            return response()->json(['error' => ['code' => 'workflow_revision_conflict']], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => ['code' => 'invalid_workflow_definition']], 422);
        } catch (DomainException $e) {
            return response()->json(['error' => ['code' => 'workflow_conflict']], 409);
        }
    }
}
