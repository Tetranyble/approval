<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class WorkflowDraftResource extends JsonResource
{
    public function toArray($request): array
    {
        $record = $this->resource;

        return [
            'uuid' => $record->uuid,
            'workflow_key' => $record->workflowKey,
            'version_id' => $record->versionId,
            'content_hash' => $record->contentHash,
            'revision' => $record->revision,
            'status' => $record->status,
            'definition' => $record->definition,
            'created_at' => $record->createdAt->format(DATE_ATOM),
            'updated_at' => $record->updatedAt->format(DATE_ATOM),
        ];
    }
}
