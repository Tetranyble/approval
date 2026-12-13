<?php

namespace Tetranyble\Approval\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Configuration\WorkflowValidator;
use Tetranyble\Approval\Domain\Coordination\CoordinationMode;
use Tetranyble\Approval\Domain\Decision\Rules\ThresholdRule;

class WorkflowCompilerTest extends TestCase
{
    private function compiler(): WorkflowCompiler
    {
        return new WorkflowCompiler(
            governance: new GovernanceRequirements(
                humanAtEveryLeaf: true,
                mandatoryHumanSod: [
                    'NO_SELF_APPROVAL',
                    'MAKER_CHECKER',
                ],
            ),

            registeredReviewHandlers: [
                'HUMAN_REVIEW',
            ],

            registeredAutomatedRuleVersions: [
                'LOW_RISK_TRANSFER@1',
            ],

            registeredEscalationHandlers: [
                'NOTIFY_SUPERVISOR',
            ],
        );
    }

    private function config(): array
    {
        return [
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
    }

    public function test_valid_workflow_compiles(): void
    {
        $definition = WorkflowDefinition::fromArray(
            $this->config()
        );

        $compiled = $this->compiler()->compile(
            $definition
        );

        self::assertCount(2, $compiled->stages());

        self::assertInstanceOf(
            ThresholdRule::class,
            $compiled->stage('COMMITTEE')->decision
        );

        self::assertSame(
            CoordinationMode::PARALLEL,
            $compiled->stage('COMMITTEE')->coordination
        );

        // Two configured constraints plus two mandatory
        // constraints injected by trusted governance.
        self::assertCount(
            4,
            $compiled->stage('COMMITTEE')->sod
        );

        self::assertSame(
            [],
            (new WorkflowValidator(
                $this->compiler()
            ))->validate($definition)
        );
    }

    public function test_workflow_requires_workspace_id(): void
    {
        $config = $this->config();
        unset($config['workspace_id']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('workflow.workspace_id: required');

        WorkflowDefinition::fromArray($config);
    }

    public function test_unknown_workflow_identity_fields_are_rejected(): void
    {
        $config = $this->config();
        $config['unexpected_scope'] = 'another-workspace';

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('workflow.unexpected_scope: unknown field');

        WorkflowDefinition::fromArray($config);
    }

    public function test_workspace_definition_hash_is_canonical(): void
    {
        $config = $this->config();
        $definition = WorkflowDefinition::fromArray($config);

        self::assertSame('bank-001', $definition->workspaceId);
        self::assertSame(
            $definition->contentHash,
            WorkflowDefinition::fromArray(array_reverse($config, true))->contentHash
        );

        $config['workspace_id'] = 'another-workspace';

        self::assertNotSame(
            $definition->contentHash,
            WorkflowDefinition::fromArray($config)->contentHash
        );
    }

    public function test_unknown_automated_rule_is_rejected(): void
    {
        $config = $this->config();

        $config['stages'][1]['authorization']['rule_version'] = 99;

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }

    public function test_unordered_group_cannot_be_sequential(): void
    {
        $config = $this->config();

        $config['stages'][1]['coordination'] =
            'SEQUENTIAL';

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }

    public function test_unknown_cross_stage_reference_fails(): void
    {
        $config = $this->config();

        $config['stages'][1]['sod'][1]['prior_stages'] = ['UNKNOWN'];

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }

    public function test_unreachable_explicit_quorum_fails(): void
    {
        $config = $this->config();

        $config['stages'][1]['assignment'] = [
            'strategy' => 'USER',
            'user_ids' => ['alice', 'bob'],
        ];

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }

    public function test_conditional_terminal_leaf_fails(): void
    {
        $config = $this->config();

        $config['stages'][1]['when'] = [
            'flag' => 'highRisk',
            'equals' => true,
        ];

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }

    public function test_unregistered_review_handler_fails(): void
    {
        $config = $this->config();

        $config['stages'][1]['on_review'] = [
            'handler_key' => 'UNKNOWN',
        ];

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }

    public function test_missing_human_decision_rule_fails(): void
    {
        $config = $this->config();

        $config['stages'][1]['decision'] = null;

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->compiler()->compile(
            WorkflowDefinition::fromArray($config)
        );
    }
}
