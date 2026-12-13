<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApprovalRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ApprovalPublicFields::detail($this->resource);
    }
}
