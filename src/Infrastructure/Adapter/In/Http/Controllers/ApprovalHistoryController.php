<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests\ApprovalPageRequest;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\ApprovalPageResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class ApprovalHistoryController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalQueries $queries,
    ) {}

    public function __invoke(ApprovalPageRequest $request, string $uuid): ApprovalPageResource
    {
        $principal = $this->context->principal($request);
        $page = $this->queries->history(
            $principal->workspaceId, $this->context->internalRequestId($principal->workspaceId, $uuid), $principal->actorId, $request->before(), $request->limit(),
        );
        abort_if($page === null, 404);

        return new ApprovalPageResource($page);
    }
}
