<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class RevokeApprovalDelegationRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'reason_code' => ['required', 'regex:/^[A-Z][A-Z0-9_]{0,79}$/D'],
        ];
    }
}
