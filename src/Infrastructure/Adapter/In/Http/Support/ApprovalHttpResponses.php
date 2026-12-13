<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support;

use DomainException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\ApprovalOperationResource;

class ApprovalHttpResponses
{
    /** Application authorization exceptions are intentionally NOT caught. */
    public static function command(
        callable $operation,
        ApprovalHttpContext $context,
        string $workspaceId,
        int $successStatus = 200
    ): JsonResponse {
        try {
            /** @var ApprovalOperationResult $result */
            $result = $operation();
            $result = new ApprovalOperationResult(
                requestId: $context->publicRequestUuid($workspaceId, $result->requestId),
                status: $result->status,
                replayed: $result->replayed,
                decisionRecorded: $result->decisionRecorded,
                reasonCode: $result->reasonCode,
            );

            return (new ApprovalOperationResource($result))->response()
                ->setStatusCode($result->replayed ? 200 : $successStatus);
        } catch (ConcurrencyConflict $e) {
            return response()->json(['error' => [
                'code' => 'approval_concurrency_conflict',
                'message' => 'The approval was updated by another command.',
            ]], 409);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => [
                'code' => 'invalid_approval_command',
                'message' => 'Invalid approval command.',
            ]], 422);
        } catch (DomainException $e) {
            $notFound = $e->getMessage() === 'Approval request not found';

            return response()->json(['error' => [
                'code' => $notFound ? 'approval_not_found' : 'approval_conflict',
                'message' => $notFound
                    ? 'Approval request not found.'
                    : 'Approval command rejected by workflow policy or current state.',
            ]], $notFound ? 404 : 409);
        }
    }
}
