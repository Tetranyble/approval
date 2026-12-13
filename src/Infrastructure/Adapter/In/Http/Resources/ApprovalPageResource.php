<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApprovalPageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'items' => array_map([ApprovalPublicFields::class, 'item'], $this->resource['items']),
            'next_cursor' => $this->resource['next_cursor'],
        ];
    }
}
