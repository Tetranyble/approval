<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\In\ApprovalAssignmentAdministration;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\SyncWorkflowAssignmentsRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class WorkflowAssignmentController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalAssignmentAdministration $administration,
    ) {}

    public function index(Request $request, string $uuid, string $stageKey): JsonResponse
    {
        $principal = $this->context->principal($request);

        return $this->respond(fn () => $this->administration->positions($principal->workspaceId, $principal->actorId, $uuid, $stageKey));
    }

    public function update(SyncWorkflowAssignmentsRequest $request, string $uuid, string $stageKey): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return $this->respond(fn () => $this->administration->sync(
            $principal->workspaceId, $principal->actorId, $uuid, $stageKey, $data['assignments'], (int) $data['expected_revision'],
        ));
    }

    private function respond(callable $operation): JsonResponse
    {
        try {
            $view = $operation();

            return response()->json(['data' => $view])->header('ETag', '"'.$view['revision'].'"');
        } catch (ConcurrencyConflict) {
            return response()->json(['error' => ['code' => 'assignment_revision_conflict']], 409);
        } catch (InvalidArgumentException) {
            return response()->json(['error' => ['code' => 'invalid_assignment']], 422);
        } catch (DomainException) {
            return response()->json(['error' => ['code' => 'assignment_conflict']], 409);
        }
    }
}
