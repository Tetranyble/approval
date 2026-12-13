<?php

namespace Tetranyble\Approval\Application\Configuration;

class WorkflowDefinition
{
    private function __construct(
        public string $workspaceId,
        public string $workflowKey,
        public string $versionId,
        public array $stages,
        public string $contentHash,
    ) {}

    public static function fromArray(
        array $data
    ): self {
        // Preserve hashes of immutable definitions published before the column rename.
        // Legacy JSON remains immutable. Only the read-time input is adapted.
        $canonicalSource = $data;
        if (array_key_exists('tenant_id', $data) && ! array_key_exists('workspace_id', $data)) {
            $data['workspace_id'] = $data['tenant_id'];
            unset($data['tenant_id']);
        }

        ConfigInput::fields(
            $data,
            [
                'workspace_id',
                'workflow_key',
                'version_id',
                'stages',
            ],
            [],
            'workflow'
        );

        $stages = ConfigInput::list(
            $data['stages'],
            'workflow.stages'
        );

        if ($stages === []) {
            throw new \InvalidArgumentException(
                'workflow.stages: at least one stage required'
            );
        }

        return new self(
            workspaceId: ConfigInput::text(
                $data['workspace_id'],
                'workflow.workspace_id'
            ),
            workflowKey: ConfigInput::identifier(
                $data['workflow_key'],
                'workflow.workflow_key'
            ),
            versionId: ConfigInput::text(
                $data['version_id'],
                'workflow.version_id'
            ),
            stages: $stages,
            contentHash: hash(
                'sha256',
                json_encode(
                    self::canonicalize($canonicalSource),
                    JSON_THROW_ON_ERROR |
                    JSON_UNESCAPED_SLASHES
                )
            ),
        );
    }

    private static function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonicalize($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
