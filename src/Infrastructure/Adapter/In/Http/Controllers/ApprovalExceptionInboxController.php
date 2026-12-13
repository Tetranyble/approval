<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ApprovalPageRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\ApprovalPageResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class ApprovalExceptionInboxController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalQueries $queries,
    ) {}

    public function __invoke(ApprovalPageRequest $request): ApprovalPageResource
    {
        $principal = $this->context->principal($request);

        return new ApprovalPageResource($this->queries->exceptionInbox(
            $principal->workspaceId, $principal->actorId, $request->before(), $request->limit(),
        ));
    }
}
