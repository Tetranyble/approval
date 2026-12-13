<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class ResubmitApprovalRequest extends ApprovalApiRequest
{
    public function rules(): array
    {
        return $this->commandRules();
    }
}
