<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class ValidateWorkflowDraftController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalWorkflowAdministration $administration,
    ) {}

    public function __invoke(Request $request, string $uuid): JsonResponse
    {
        $principal = $this->context->principal($request);
        $errors = $this->administration->validateDraft($principal->workspaceId, $principal->actorId, $uuid);

        return response()->json(['valid' => $errors === [], 'errors' => $errors]);
    }
}
