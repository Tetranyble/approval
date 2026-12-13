<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ApprovalIndexRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\SubmitApprovalRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\ApprovalPageResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\ApprovalRequestResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpResponses;

class ApprovalRequestController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalApplication $application,
        private readonly ApprovalQueries $queries,
    ) {}

    public function index(ApprovalIndexRequest $request): ApprovalPageResource
    {
        $principal = $this->context->principal($request);

        return new ApprovalPageResource($this->queries->search(
            $principal->workspaceId, $principal->actorId,
            $request->validated('status'), $request->before(), $request->limit(),
        ));
    }

    public function store(SubmitApprovalRequest $request): JsonResponse
    {
        $principal = $this->context->principal($request);
        $input = $request->validated();

        return ApprovalHttpResponses::command(fn () => $this->application->submit(new SubmitApproval(
            workspaceId: $principal->workspaceId,
            workflowKey: $input['workflow_key'],
            subjectType: $input['subject_type'],
            subjectId: $input['subject_id'],
            actorId: $principal->actorId,
            commandKey: $input['command_key'],
        )), $this->context, $principal->workspaceId, 201);
    }

    public function show(Request $request, string $uuid): ApprovalRequestResource
    {
        $principal = $this->context->principal($request);
        $view = $this->queries->find($principal->workspaceId, $this->context->internalRequestId($principal->workspaceId, $uuid), $principal->actorId);
        abort_if($view === null, 404);

        return new ApprovalRequestResource($view);
    }
}
