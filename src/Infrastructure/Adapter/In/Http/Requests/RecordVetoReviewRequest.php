<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Validation\Rule;
use Tetranyble\Approval\Domain\Rejection\VetoReview;

class RecordVetoReviewRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'stage_key' => ['required', 'string', 'max:80'],
            'decision' => ['required', Rule::enum(VetoReview::class)],
            'reason_code' => ['nullable', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D',
                Rule::requiredIf(fn () => $this->input('decision') === VetoReview::VETOED->value)],
        ];
    }
}
