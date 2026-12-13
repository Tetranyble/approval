<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class WorkflowAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function protectedFields(): array
    {
        return [
            'workspace_id' => ['prohibited'], 'tenant_id' => ['prohibited'],
            'id' => ['prohibited'], 'uuid' => ['prohibited'],
            'actor_id' => ['prohibited'], 'created_by' => ['prohibited'],
            'updated_by' => ['prohibited'], 'content_hash' => ['prohibited'],
            'draft_revision' => ['prohibited'], 'published_at' => ['prohibited'],
            'active_workflow_id' => ['prohibited'],
        ];
    }
}
