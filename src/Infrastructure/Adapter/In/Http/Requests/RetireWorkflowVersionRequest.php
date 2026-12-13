<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class RetireWorkflowVersionRequest extends WorkflowAdminRequest
{
    public function rules(): array
    {
        return [
            ...$this->protectedFields(),
            'reason_code' => ['required', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
        ];
    }
}
