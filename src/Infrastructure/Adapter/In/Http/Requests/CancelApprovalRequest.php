<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class CancelApprovalRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'reason_code' => ['required', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
        ];
    }
}
