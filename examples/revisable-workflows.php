<?php

// Host-owned example definitions. Replace workspace and resolve GROUP membership
// from the selected Unit Head and the required role holders before submitting.
$stage = static fn (string $group, string $policy, bool $defer, array $timeout): array => [
    'key' => 'SIGN_OFF',
    'depends_on' => [],
    'authorization' => ['mode' => 'MANUAL'],
    'decision' => ['type' => 'ALL'],
    'assignment' => ['strategy' => 'GROUP', 'name' => $group],
    'coordination' => 'PARALLEL',
    'rejection' => [['type' => 'ANY_REJECT']],
    'timeout' => $timeout,
    'delegation' => 'DISABLED',
    'sod' => [],
    'requester_auto_sign' => true,
    'revision_policy' => $policy,
    'allow_defer' => $defer,
    'allow_cancel' => false,
    'allow_abstain' => false,
    'require_rejection_reason' => true,
];

$definition = static fn (string $key, array $signOff): array => [
    'workspace_id' => 'example-workspace',
    'workflow_key' => $key,
    'version_id' => 'v1',
    'stages' => [$signOff],
];

$dailyReminder = [['id' => 'REMIND_24H', 'type' => 'REMIND', 'after_seconds' => 86400]];

return [
    'payment_requisition' => $definition('PAYMENT_REQUISITION', $stage(
        'REQUISITION_SIGNERS', 'PRESERVE_UNCHANGED', false, $dailyReminder,
    )),
    'change_request' => $definition('IT_CHANGE_REQUEST', $stage(
        'CHANGE_REQUEST_SIGNERS', 'RESET', true, $dailyReminder,
    )),
    'emergency_change_request' => $definition('IT_CHANGE_REQUEST_EMERGENCY', $stage(
        'CHANGE_REQUEST_SIGNERS', 'RESET', true, [
            ['id' => 'REMIND_10M', 'type' => 'REMIND', 'after_seconds' => 600],
            ['id' => 'REMIND_20M', 'type' => 'REMIND', 'after_seconds' => 1200],
            ['id' => 'EXPIRE_30M', 'type' => 'EXPIRE', 'after_seconds' => 1800],
        ],
    )),
];
