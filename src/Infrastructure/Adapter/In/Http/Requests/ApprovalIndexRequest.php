<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Validation\Rule;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;

class ApprovalIndexRequest extends ApprovalPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', Rule::enum(ApprovalRequestStatus::class)],
        ];
    }
}
