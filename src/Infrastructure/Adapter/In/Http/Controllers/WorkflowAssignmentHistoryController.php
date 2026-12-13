<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalAssignmentAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class WorkflowAssignmentHistoryController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalAssignmentAdministration $administration,
    ) {}

    public function __invoke(Request $request, string $uuid, string $stageKey): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        try {
            return response()->json(['data' => $this->administration->history(
                $principal->workspaceId, $principal->actorId, $uuid, $stageKey, (int) ($data['limit'] ?? 50),
            )]);
        } catch (DomainException) {
            return response()->json(['error' => ['code' => 'assignment_conflict']], 409);
        }
    }
}
