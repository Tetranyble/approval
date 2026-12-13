<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class ApprovalApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The host policy guard performs operation-specific authorization later.
        return $this->user() !== null;
    }

    /** @return array<string,mixed> */
    protected function protectedFields(): array
    {
        return [
            'workspace_id' => ['prohibited'],
            'uuid' => ['prohibited'],
            'id' => ['prohibited'],
            'request_id' => ['prohibited'],
            'approval_id' => ['prohibited'],
            'actor_id' => ['prohibited'],
            'requester_id' => ['prohibited'],
            'maker_id' => ['prohibited'],
            'status' => ['prohibited'],
            'storage_version' => ['prohibited'],
            'routing_facts' => ['prohibited'],
            'facts_hash' => ['prohibited'],
            'signature_fingerprint' => ['prohibited'],
            'predecessor_request_id' => ['prohibited'],
            'automatic' => ['prohibited'],
            'retained_from_decision_id' => ['prohibited'],
        ];
    }

    /** @return array<string,mixed> */
    protected function commandRules(): array
    {
        return [
            ...$this->protectedFields(),
            'command_key' => ['required', 'string', 'min:8', 'max:128', 'regex:/^[A-Za-z0-9][A-Za-z0-9_:.\\-]{7,127}$/D'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Mandatory transport-level idempotency key; body value is never authoritative.
        $this->merge(['command_key' => $this->header('Idempotency-Key')]);
    }
}
