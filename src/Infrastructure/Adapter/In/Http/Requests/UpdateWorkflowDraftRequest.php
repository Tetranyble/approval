<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class UpdateWorkflowDraftRequest extends WorkflowAdminRequest
{
    protected function prepareForValidation(): void
    {
        // Revision must come from an HTTP conditional request, not a mutable JSON field.
        $match = $this->header('If-Match');
        $this->merge(['expected_revision' => is_string($match) && preg_match('/^"([1-9][0-9]*)"$/D', $match, $groups)
            ? (int) $groups[1] : $match]);
    }

    public function rules(): array
    {
        return [
            ...$this->protectedFields(),
            'workflow_key' => ['prohibited'], 'version_id' => ['prohibited'],
            'stages' => ['required', 'array', 'min:1', 'max:100'],
            'stages.*' => ['required', 'array'],
            'expected_revision' => ['required', 'integer', 'min:1'],
        ];
    }
}
