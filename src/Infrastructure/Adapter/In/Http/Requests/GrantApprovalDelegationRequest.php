<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Validation\Rule;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;

class GrantApprovalDelegationRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'scope_key' => ['required', 'string', 'max:120'],
            'workflow_key' => ['required', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
            'stage_key' => ['nullable', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
            'principal_id' => ['required', 'string', 'max:100'],
            'delegate_id' => ['required', 'string', 'max:100', 'different:principal_id'],
            'source' => ['required', Rule::in([DelegationMode::EXPLICIT->value, DelegationMode::AUTHORIZED_SUBSTITUTE->value])],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after:valid_from'],
            'reason_code' => ['required', 'regex:/^[A-Z][A-Z0-9_]{0,79}$/D'],
            'grant_id' => ['prohibited'],
            'authorized_by' => ['prohibited'],
            'revoked_at' => ['prohibited'],
        ];
    }
}
