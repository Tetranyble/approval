<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\In\Http\Requests;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\HostReference;

class SyncWorkflowAssignmentsRequest extends WorkflowAdminRequest
{
    protected function prepareForValidation(): void
    {
        $match = $this->header('If-Match');
        $this->merge(['expected_revision' => is_string($match) && preg_match('/^"(0|[1-9][0-9]*)"$/D', $match, $groups)
            ? $groups[1] : $match]);
    }

    public function rules(): array
    {
        return [
            ...$this->protectedFields(),
            'expected_revision' => ['required', 'integer', 'min:0'],
            'assignments' => ['present', 'array', 'max:100'],
            'assignments.*' => ['required', 'array:position_key,actor_id'],
            'assignments.*.position_key' => ['required', 'string', 'max:80', 'distinct:strict'],
            'assignments.*.actor_id' => ['required', static function ($attribute, $value, $fail): void {
                try {
                    HostReference::normalize($value);
                } catch (InvalidArgumentException) {
                    $fail('The actor identifier must be a valid host reference.');
                }
            }],
        ];
    }
}
