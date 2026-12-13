<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Validation\Rule;
use Tetranyble\Approval\Domain\Decision\Vote;

class CastDecisionRequest extends ApprovalApiRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        if (is_int($this->input('principal_id'))) {
            $this->merge(['principal_id' => (string) $this->input('principal_id')]);
        }
    }

    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'stage_key' => ['required', 'string', 'max:80'],
            'principal_id' => ['required', 'string', 'max:100'],
            'vote' => ['required', Rule::enum(Vote::class)],
            'reason_code' => ['nullable', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
        ];
    }
}
