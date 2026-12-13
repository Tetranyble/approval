<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class WorkflowVersionResource extends JsonResource
{
    public function toArray($request): array
    {
        $record = $this->resource;

        return [
            'uuid' => $record->uuid,
            'workflow_key' => $record->workflowKey,
            'version_id' => $record->versionId,
            'content_hash' => $record->contentHash,
            'is_current' => $record->isCurrent,
            'definition' => $record->definition,
            'published_at' => $record->publishedAt->format(DATE_ATOM),
        ];
    }
}
