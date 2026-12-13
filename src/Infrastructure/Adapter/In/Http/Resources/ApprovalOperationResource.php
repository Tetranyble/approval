<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApprovalOperationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->resource->requestId,
            'status' => $this->resource->status->value,
            'replayed' => $this->resource->replayed,
            'decision_recorded' => $this->resource->decisionRecorded,
            'reason_code' => $this->resource->reasonCode,
        ];
    }
}
