<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class SubmitApprovalRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'workflow_key' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/D'],
            'subject_type' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/D'],
            'subject_id' => ['required', 'string', 'max:160'],
        ];
    }
}
