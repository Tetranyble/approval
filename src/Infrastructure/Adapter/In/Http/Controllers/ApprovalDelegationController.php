<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Commands\GrantApprovalDelegation;
use Tetranyble\Approval\Application\Port\In\ApprovalDelegationAdministration;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\GrantApprovalDelegationRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ListApprovalDelegationsRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\DelegationGrantResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\DelegationAdminResponses;

class ApprovalDelegationController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalDelegationAdministration $administration,
    ) {}

    public function index(ListApprovalDelegationsRequest $request)
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return DelegationGrantResource::collection($this->administration->list(
            $principal->workspaceId, $principal->actorId, $data['workflow_key'] ?? null, (int) ($data['limit'] ?? 50)
        ));
    }

    public function store(GrantApprovalDelegationRequest $request): JsonResponse
    {
        $principal = $this->context->principal($request);
        $data = $request->validated();

        return DelegationAdminResponses::write(fn () => $this->administration->grant(new GrantApprovalDelegation(
            workspaceId: $principal->workspaceId,
            actorId: $principal->actorId,
            scopeKey: $data['scope_key'],
            workflowKey: $data['workflow_key'],
            stageKey: $data['stage_key'] ?? null,
            principalId: $data['principal_id'],
            delegateId: $data['delegate_id'],
            source: DelegationMode::from($data['source']),
            validFrom: new DateTimeImmutable($data['valid_from']),
            validUntil: new DateTimeImmutable($data['valid_until']),
            commandKey: $data['command_key'],
            reasonCode: $data['reason_code'],
        )), 201);
    }

    public function show(Request $request, string $uuid): DelegationGrantResource
    {
        $principal = $this->context->principal($request);
        $grant = $this->administration->find($principal->workspaceId, $principal->actorId, $uuid);
        abort_if($grant === null, 404);

        return new DelegationGrantResource($grant);
    }
}
