<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;
use Tetranyble\Approval\Application\Port\In\ApprovalDelegationAdministration;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\DelegationEventResource;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

class ApprovalDelegationHistoryController extends Controller
{
    public function __construct(
        private readonly ApprovalHttpContext $context,
        private readonly ApprovalDelegationAdministration $administration,
    ) {}

    public function __invoke(Request $request, string $uuid): AnonymousResourceCollection
    {
        $principal = $this->context->principal($request);
        $limit = filter_var($request->query('limit', 50), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 100) {
            abort(422);
        }

        return DelegationEventResource::collection($this->administration->history(
            $principal->workspaceId, $principal->actorId, $uuid, $limit,
        ));
    }
}
