<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListApprovalDelegationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'workflow_key' => ['sometimes', 'string', 'max:80', 'regex:/^[A-Z][A-Z0-9_]*$/D'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'workspace_id' => ['prohibited'], 'actor_id' => ['prohibited'],
        ];
    }
}
