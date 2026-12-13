<?php

/**
 * The configuration describes all nine categories per stage. Fields unrelated to a particular
 * authorization mode must be explicitly null or empty, rather than silently ignored.
 *
 * Example: Loan disbursement workflow
 * The following is a sample PHP representation of the configuration. It is JSON-compatible.
 */
$config = [
    'workspace_id' => 'bank-001',
    'workflow_key' => 'LOAN_APPROVAL',
    'version_id' => 'version-7',

    'stages' => [
        [
            'key' => 'MANAGER',
            'depends_on' => [],

            'authorization' => [
                'mode' => 'MANUAL',
            ],

            'decision' => [
                'type' => 'ANY_ONE',
            ],

            'assignment' => [
                'strategy' => 'HIERARCHY',
                'level' => 1,
            ],

            'coordination' => 'SEQUENTIAL',

            'rejection' => [
                ['type' => 'ANY_REJECT'],
            ],

            'timeout' => [
                [
                    'id' => 'remind_12h',
                    'type' => 'REMIND',
                    'after_seconds' => 43200,
                ],
                [
                    'id' => 'expire_72h',
                    'type' => 'EXPIRE',
                    'after_seconds' => 259200,
                ],
            ],

            'delegation' => 'EXPLICIT',

            'sod' => [
                ['type' => 'NO_SELF_APPROVAL'],
            ],
        ],

        [
            'key' => 'COMMITTEE',

            'depends_on' => [
                ['stage' => 'MANAGER'],
            ],

            'authorization' => [
                'mode' => 'HYBRID',
                'rule_key' => 'LOW_RISK_TRANSFER',
                'rule_version' => 1,
            ],

            'decision' => [
                'type' => 'THRESHOLD',
                'count' => 3,
            ],

            'assignment' => [
                'strategy' => 'GROUP',
                'name' => 'CREDIT_COMMITTEE',
            ],

            'coordination' => 'PARALLEL',

            'rejection' => [
                ['type' => 'QUORUM_IMPOSSIBLE'],
                [
                    'type' => 'VETO',
                    'reviewer_ids' => ['compliance-01'],
                ],
            ],

            'timeout' => [],
            'delegation' => 'DISABLED',

            'sod' => [
                [
                    'type' => 'DISTINCT_APPROVERS',
                    'minimum' => 3,
                ],
                [
                    'type' => 'CROSS_STAGE_DISTINCTNESS',
                    'prior_stages' => ['MANAGER'],
                ],
            ],

            'on_review' => [
                'handler_key' => 'HUMAN_REVIEW',
            ],
        ],
    ],
];

return $config;
