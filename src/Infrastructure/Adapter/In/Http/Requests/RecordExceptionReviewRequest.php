<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Validation\Rule;
use Tetranyble\Approval\Domain\Authorization\ExceptionReviewDecision;

class RecordExceptionReviewRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'stage_key' => ['required', 'string', 'max:80'],
            'decision' => ['required', Rule::enum(ExceptionReviewDecision::class)],
            'reason_code' => ['required', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
        ];
    }
}
