<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

class PublishWorkflowDraftRequest extends WorkflowAdminRequest
{
    protected function prepareForValidation(): void
    {
        $match = $this->header('If-Match');
        $this->merge(['expected_revision' => is_string($match) && preg_match('/^"([1-9][0-9]*)"$/D', $match, $groups)
            ? (int) $groups[1] : $match]);
    }

    public function rules(): array
    {
        return [...$this->protectedFields(), 'expected_revision' => ['required', 'integer', 'min:1']];
    }
}
