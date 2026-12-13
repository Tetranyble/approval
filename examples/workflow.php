<?php

// Minimal supported manual workflow. Replace workspace, workflow, version and principal IDs.
$stage = static fn (string $key, array $deps, string $principal, array $timeout = []): array => [
    'key' => $key,
    'depends_on' => $deps,
    'authorization' => ['mode' => 'MANUAL'],
    'decision' => ['type' => 'ANY_ONE'],
    'assignment' => ['strategy' => 'USER', 'user_ids' => [$principal]],
    'coordination' => 'SEQUENTIAL',
    'rejection' => [['type' => 'ANY_REJECT']],
    'timeout' => $timeout,
    'delegation' => 'DISABLED',
    'sod' => [['type' => 'NO_SELF_APPROVAL']],
];

return [
    'workspace_id' => 'workspace-1', 'workflow_key' => 'LOAN', 'version_id' => 'v1',
    'stages' => [
        $stage('MANAGER', [], 'alice', [
            ['id' => 'expire_1h', 'type' => 'EXPIRE', 'after_seconds' => 3600],
        ]),
        $stage('COMMITTEE', [['stage' => 'MANAGER']], 'bob'),
    ],
];
