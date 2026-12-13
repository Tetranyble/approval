<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Validation\Rule;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;

class RequestApprovalRevisionRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return [
            ...$this->commandRules(),
            'stage_key' => ['required', 'string', 'max:80'],
            'disposition' => ['required', Rule::enum(RevisionDisposition::class)],
            'comment' => ['required', 'string', 'max:2000'],
        ];
    }
}
