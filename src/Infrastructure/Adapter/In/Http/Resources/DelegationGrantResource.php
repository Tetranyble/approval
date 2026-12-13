<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DelegationGrantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $grant = $this->resource;

        return [
            'uuid' => $grant->uuid,
            'scope_key' => $grant->scopeKey,
            'workflow_key' => $grant->workflowKey,
            'stage_key' => $grant->stageKey,
            'principal_id' => $grant->principalId,
            'delegate_id' => $grant->delegateId,
            'source' => $grant->source->value,
            'valid_from' => $grant->validFrom->format(DATE_ATOM),
            'valid_until' => $grant->validUntil->format(DATE_ATOM),
            'revoked_at' => $grant->revokedAt?->format(DATE_ATOM),
        ];
    }
}
