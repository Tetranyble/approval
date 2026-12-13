<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class CreateWorkflowDraftRequest extends WorkflowAdminRequest
{
    public function rules(): array
    {
        return [
            ...$this->protectedFields(),
            'workflow_key' => ['required', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
            'version_id' => ['required', 'string', 'max:100'],
            'stages' => ['required', 'array', 'min:1', 'max:100'],
            'stages.*' => ['required', 'array'],
        ];
    }
}
