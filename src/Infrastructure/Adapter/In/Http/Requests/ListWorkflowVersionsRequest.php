<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class ListWorkflowVersionsRequest extends WorkflowAdminRequest
{
    public function rules(): array
    {
        return [
            'workflow_key' => ['sometimes', 'string', 'max:80'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
