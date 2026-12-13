<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\Out\Persistence\BusinessExecutionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class ApprovalBusinessExecutionController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalQueries $queries,
        private readonly BusinessExecutionRepository $business,
    ) {}

    public function __invoke(Request $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);
        $internal = $this->context->internalRequestId($principal->workspaceId, $uuid);
        // Enforce the same host-owned per-request read permission as show().
        $approval = $this->queries->find($principal->workspaceId, $internal, $principal->actorId);
        abort_if($approval === null, 404);
        $execution = $this->business->status($principal->workspaceId, $internal);

        return response()->json(['data' => $execution === null ? [
            'status' => $approval['status'] === 'AUTHORIZED' ? 'AWAITING_DISPATCH' : 'NOT_AUTHORIZED',
        ] : [
            'uuid' => $execution->uuid,
            'status' => $execution->state,
            'attempts' => $execution->attempts,
            'succeeded_at' => $execution->succeededAt?->format(DATE_ATOM),
            'failed_at' => $execution->failedAt?->format(DATE_ATOM),
        ]]);
    }
}
