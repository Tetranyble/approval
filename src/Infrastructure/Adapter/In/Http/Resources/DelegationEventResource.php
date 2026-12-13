<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DelegationEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $event = $this->resource;

        return [
            'uuid' => $event->uuid,
            'event_type' => $event->eventType,
            'reason_code' => $event->reasonCode,
            'occurred_at' => $event->occurredAt->format(DATE_ATOM),
        ];
    }
}
