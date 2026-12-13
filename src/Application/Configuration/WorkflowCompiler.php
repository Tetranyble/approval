<?php

namespace Tetranyble\Approval\Application\Configuration;

use InvalidArgumentException;
use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;
use Tetranyble\Approval\Domain\Assignment\SignatoryPosition;
use Tetranyble\Approval\Domain\Authorization\AuthorizationMode;
use Tetranyble\Approval\Domain\Authorization\AuthorizationPolicy;
use Tetranyble\Approval\Domain\Coordination\CoordinationMode;
use Tetranyble\Approval\Domain\Decision\CompositeOperator;
use Tetranyble\Approval\Domain\Decision\DecisionRule;
use Tetranyble\Approval\Domain\Decision\DecisionStrategy;
use Tetranyble\Approval\Domain\Decision\Rules\AllRule;
use Tetranyble\Approval\Domain\Decision\Rules\AnyOneRule;
use Tetranyble\Approval\Domain\Decision\Rules\CompositeRule;
use Tetranyble\Approval\Domain\Decision\Rules\ThresholdRule;
use Tetranyble\Approval\Domain\Decision\Rules\WeightedRule;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicyConfig;
use Tetranyble\Approval\Domain\Rejection\RejectionPolicyType;
use Tetranyble\Approval\Domain\Request\RevisionPolicy;
use Tetranyble\Approval\Domain\Routing\FlagCondition;
use Tetranyble\Approval\Domain\Routing\StageDefinition;
use Tetranyble\Approval\Domain\Routing\StageDependency;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\ConflictingRoles;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\CrossStageDistinctness;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\DistinctApprovers;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\MakerChecker;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\NoSelfApproval;
use Tetranyble\Approval\Domain\SeparationOfDuties\Constraints\RoleConflict;
use Tetranyble\Approval\Domain\Timeout\TimeoutActionType;
use Tetranyble\Approval\Domain\Timeout\TimeoutPolicy;
use Tetranyble\Approval\Domain\Timeout\TimeoutSchedule;

class WorkflowCompiler
{
    /**
     * @param  list<string>  $registeredReviewHandlers
     * @param  list<string>  $registeredCustomRejectionKeys
     * @param  list<string>  $registeredAutomatedRuleVersions
     * @param  list<string>  $registeredDynamicAssignmentKeys
     * @param  list<string>  $registeredEscalationHandlers
     */
    public function __construct(
        private GovernanceRequirements $governance =
        new GovernanceRequirements,

        private array $registeredReviewHandlers = [],

        private array $registeredCustomRejectionKeys = [],

        private array $registeredAutomatedRuleVersions = [],

        private array $registeredDynamicAssignmentKeys = [],

        private array $registeredEscalationHandlers = [],
    ) {}

    public function compile(
        WorkflowDefinition $definition
    ): CompiledWorkflow {
        $rawByKey = [];
        $routingStages = [];
        $depsByKey = [];
        $conditionalKeys = [];

        // First pass: Build and validate the DAG.
        foreach ($definition->stages as $index => $source) {
            $path = "stages[{$index}]";

            $stage = ConfigInput::object($source, $path);

            ConfigInput::fields(
                $stage,
                [
                    'key',
                    'depends_on',
                    'authorization',
                    'decision',
                    'assignment',
                    'coordination',
                    'rejection',
                    'timeout',
                    'delegation',
                    'sod',
                ],
                [
                    'when',
                    'voter_weights',
                    'on_review',
                    'requester_auto_sign',
                    'revision_policy',
                    'allow_defer',
                    'allow_cancel',
                    'allow_abstain',
                    'require_rejection_reason',
                ],
                $path
            );

            $key = ConfigInput::identifier(
                $stage['key'],
                "{$path}.key"
            );

            if (isset($rawByKey[$key])) {
                throw new InvalidArgumentException(
                    "{$path}.key: duplicate stage {$key}"
                );
            }

            $rawByKey[$key] = $stage;

            $dependencies = [];
            $depsByKey[$key] = [];

            foreach (
                ConfigInput::list(
                    $stage['depends_on'],
                    "{$path}.depends_on"
                ) as $i => $entry
            ) {
                $p = "{$path}.depends_on[{$i}]";

                $d = ConfigInput::object($entry, $p);

                ConfigInput::fields(
                    $d,
                    ['stage'],
                    ['allow_skipped'],
                    $p
                );

                $prior = ConfigInput::identifier(
                    $d['stage'],
                    "{$p}.stage"
                );

                $allow = ConfigInput::boolean(
                    $d['allow_skipped'] ?? false,
                    "{$p}.allow_skipped"
                );

                $dependencies[] = new StageDependency(
                    $prior,
                    $allow
                );

                $depsByKey[$key][] = $prior;
            }

            $when = null;

            if (($stage['when'] ?? null) !== null) {
                $p = "{$path}.when";

                $condition = ConfigInput::object(
                    $stage['when'],
                    $p
                );

                ConfigInput::fields(
                    $condition,
                    ['flag', 'equals'],
                    [],
                    $p
                );

                $when = new FlagCondition(
                    ConfigInput::identifier(
                        $condition['flag'],
                        "{$p}.flag"
                    ),
                    ConfigInput::boolean(
                        $condition['equals'],
                        "{$p}.equals"
                    )
                );

                $conditionalKeys[$key] = true;
            }

            $routingStages[] = new StageDefinition(
                $key,
                $dependencies,
                $when
            );
        }

        // Reuse Category 2's existing graph validator.
        $graph = new WorkflowGraph($routingStages);

        $usedAsDependency = [];

        foreach ($depsByKey as $parents) {
            foreach ($parents as $parent) {
                $usedAsDependency[$parent] = true;
            }
        }

        // Second pass: Compile all category policies.
        $compiled = [];

        foreach ($rawByKey as $key => $stage) {
            $p = "stages.{$key}";

            $auth = $this->authorization(
                $stage['authorization'],
                "{$p}.authorization"
            );

            $manual = $auth->mode !==
                AuthorizationMode::RULE_BASED;

            $decision = null;
            $assignment = null;
            $coordination = null;

            if ($manual) {
                if (
                    $stage['decision'] === null ||
                    $stage['assignment'] === null ||
                    $stage['coordination'] === null
                ) {
                    throw new InvalidArgumentException(
                        "{$p}: MANUAL/HYBRID needs decision, "
                        .'assignment and coordination'
                    );
                }

                $decision = $this->decision(
                    $stage['decision'],
                    "{$p}.decision"
                );

                $assignment = $this->assignment(
                    $stage['assignment'],
                    "{$p}.assignment"
                );

                $coordination = ConfigInput::enumeration(
                    CoordinationMode::class,
                    $stage['coordination'],
                    "{$p}.coordination"
                );

                if (
                    $coordination === CoordinationMode::SEQUENTIAL &&
                    ! in_array(
                        $assignment->strategy,
                        [
                            AssignmentStrategy::USER,
                            AssignmentStrategy::HIERARCHY,
                        ],
                        true
                    )
                ) {
                    throw new InvalidArgumentException(
                        "{$p}: sequential coordination requires "
                        .'a business-ordered assignment'
                    );
                }
            } elseif (
                $stage['decision'] !== null ||
                $stage['assignment'] !== null ||
                $stage['coordination'] !== null
            ) {
                throw new InvalidArgumentException(
                    "{$p}: RULE_BASED must not specify "
                    .'human voting configuration'
                );
            }

            $sod = $this->sod(
                $stage['sod'],
                $key,
                $depsByKey,
                "{$p}.sod"
            );

            $sodNames = [];

            foreach (
                ConfigInput::list(
                    $stage['sod'],
                    "{$p}.sod"
                ) as $entry
            ) {
                $sodNames[] = $entry['type'];
            }

            if ($manual) {
                foreach (
                    $this->governance->mandatoryHumanSod as $type
                ) {
                    if (! in_array($type, $sodNames, true)) {
                        $sod[] = $type === 'NO_SELF_APPROVAL'
                            ? new NoSelfApproval
                            : new MakerChecker;
                    }
                }
            } elseif ($sod !== []) {
                throw new InvalidArgumentException(
                    "{$p}.sod: RULE_BASED has no human voting stage"
                );
            }

            $rejections = $this->rejection(
                $stage['rejection'],
                "{$p}.rejection"
            );

            if ($manual && $rejections === []) {
                throw new InvalidArgumentException(
                    "{$p}.rejection: human stage needs "
                    .'an explicit rejection policy'
                );
            }

            // Existing Category 5 requires a human
            // decision context. Prevent an unsupported
            // automated-only combination.
            if (! $manual && $rejections !== []) {
                throw new InvalidArgumentException(
                    "{$p}.rejection: pure RULE_BASED "
                    .'rejection context is not yet supported'
                );
            }

            $delegation = ConfigInput::enumeration(
                DelegationMode::class,
                $stage['delegation'],
                "{$p}.delegation"
            );

            if (
                ! $manual &&
                $delegation !== DelegationMode::DISABLED
            ) {
                throw new InvalidArgumentException(
                    "{$p}.delegation: automated-only stages "
                    .'cannot delegate human approval slots'
                );
            }

            $weights = $this->weights(
                $stage['voter_weights'] ?? [],
                $assignment,
                $stage['decision'],
                "{$p}.voter_weights"
            );

            $this->staticFeasibility(
                $stage['decision'],
                $assignment,
                $stage['sod'],
                $weights,
                $p
            );

            $review = $this->reviewHandler(
                $stage['on_review'] ?? null,
                $auth,
                "{$p}.on_review"
            );

            $autoSign = ConfigInput::boolean($stage['requester_auto_sign'] ?? false, "{$p}.requester_auto_sign");
            $revisionPolicy = ConfigInput::enumeration(
                RevisionPolicy::class, $stage['revision_policy'] ?? 'DISABLED', "{$p}.revision_policy"
            );
            $allowDefer = ConfigInput::boolean($stage['allow_defer'] ?? false, "{$p}.allow_defer");
            if ($allowDefer && $revisionPolicy === RevisionPolicy::DISABLED) {
                throw new InvalidArgumentException("{$p}: deferral requires a revision policy");
            }
            if ($autoSign || $revisionPolicy !== RevisionPolicy::DISABLED) {
                if (count($rawByKey) !== 1 || $auth->mode !== AuthorizationMode::MANUAL ||
                    ! $decision instanceof AllRule || $coordination !== CoordinationMode::PARALLEL ||
                    $delegation !== DelegationMode::DISABLED || $sod !== [] ||
                    count($rejections) !== 1 || $rejections[0]->type !== RejectionPolicyType::ANY_REJECT ||
                    isset($conditionalKeys[$key])) {
                    throw new InvalidArgumentException("{$p}: revision and requester auto-sign require a single manual parallel ALL stage, ANY_REJECT, no delegation or SoD");
                }
            }

            $compiled[$key] = new CompiledStage(
                key: $key,
                authorization: $auth,
                decision: $decision,
                assignment: $assignment,
                coordination: $coordination,
                rejection: $rejections,
                timeout: $this->timeout(
                    $stage['timeout'],
                    "{$p}.timeout"
                ),
                delegation: $delegation,
                sod: $sod,
                voterWeights: $weights,
                reviewHandler: $review,
                requesterAutoSign: $autoSign,
                revisionPolicy: $revisionPolicy,
                allowDefer: $allowDefer,
                allowCancel: ConfigInput::boolean($stage['allow_cancel'] ?? true, "{$p}.allow_cancel"),
                allowAbstain: ConfigInput::boolean($stage['allow_abstain'] ?? true, "{$p}.allow_abstain"),
                requireRejectionReason: ConfigInput::boolean($stage['require_rejection_reason'] ?? false, "{$p}.require_rejection_reason"),
            );
        }

        // Third pass: Check request completion semantics.
        foreach ($compiled as $key => $stage) {
            $leaf = ! isset($usedAsDependency[$key]);

            if ($leaf && isset($conditionalKeys[$key])) {
                throw new InvalidArgumentException(
                    "stages.{$key}: conditional terminal "
                    .'leaf cannot be skipped; add an '
                    .'unconditional final join stage'
                );
            }

            if (
                $leaf &&
                $this->governance->humanAtEveryLeaf &&
                $stage->authorization->mode ===
                AuthorizationMode::RULE_BASED
            ) {
                throw new InvalidArgumentException(
                    "stages.{$key}: governance requires "
                    .'human authorization at terminal leaves'
                );
            }
        }

        return new CompiledWorkflow(
            $definition,
            $graph,
            $compiled
        );
    }

    private function authorization(
        mixed $input,
        string $path
    ): AuthorizationPolicy {
        $v = ConfigInput::object($input, $path);

        ConfigInput::fields(
            $v,
            ['mode'],
            ['rule_key', 'rule_version'],
            $path
        );

        $mode = ConfigInput::enumeration(
            AuthorizationMode::class,
            $v['mode'],
            "{$path}.mode"
        );

        if ($mode === AuthorizationMode::MANUAL) {
            if (count($v) !== 1) {
                throw new InvalidArgumentException(
                    "{$path}: MANUAL cannot have automated rule details"
                );
            }

            return AuthorizationPolicy::manual();
        }

        if (
            ! array_key_exists('rule_key', $v) ||
            ! array_key_exists('rule_version', $v)
        ) {
            throw new InvalidArgumentException(
                "{$path}: automated mode requires "
                .'rule_key and rule_version'
            );
        }

        $key = ConfigInput::identifier(
            $v['rule_key'],
            "{$path}.rule_key"
        );

        $version = ConfigInput::integer(
            $v['rule_version'],
            "{$path}.rule_version"
        );

        if (! in_array(
            "{$key}@{$version}",
            $this->registeredAutomatedRuleVersions,
            true
        )) {
            throw new InvalidArgumentException(
                "{$path}: unregistered automated rule version"
            );
        }

        return $mode === AuthorizationMode::HYBRID
            ? AuthorizationPolicy::hybrid($key, $version)
            : AuthorizationPolicy::ruleBased($key, $version);
    }

    private function decision(
        mixed $input,
        string $path,
        int $depth = 0
    ): DecisionRule {
        if ($depth > 8) {
            throw new InvalidArgumentException(
                "{$path}: decision nesting exceeds 8"
            );
        }

        $v = ConfigInput::object($input, $path);

        $type = ConfigInput::enumeration(
            DecisionStrategy::class,
            $v['type'] ?? null,
            "{$path}.type"
        );

        return match ($type) {
            DecisionStrategy::ANY_ONE => $this->compileSimpleDecision(
                $v,
                $path,
                new AnyOneRule
            ),

            DecisionStrategy::ALL => $this->compileSimpleDecision(
                $v,
                $path,
                new AllRule
            ),

            DecisionStrategy::THRESHOLD => $this->compileThreshold($v, $path),

            DecisionStrategy::WEIGHTED => $this->compileWeighted($v, $path),

            DecisionStrategy::COMPOSITE => $this->compileComposite($v, $path, $depth),
        };
    }

    private function compileSimpleDecision(
        array $v,
        string $path,
        DecisionRule $rule
    ): DecisionRule {
        ConfigInput::fields($v, ['type'], [], $path);

        return $rule;
    }

    private function compileThreshold(
        array $v,
        string $path
    ): DecisionRule {
        ConfigInput::fields(
            $v,
            ['type'],
            ['count', 'basis_points'],
            $path
        );

        if (
            array_key_exists('count', $v) ===
            array_key_exists('basis_points', $v)
        ) {
            throw new InvalidArgumentException(
                "{$path}: specify exactly one of "
                .'count or basis_points'
            );
        }

        return array_key_exists('count', $v)
            ? new ThresholdRule(
                ConfigInput::integer(
                    $v['count'],
                    "{$path}.count"
                )
            )
            : new ThresholdRule(
                ConfigInput::integer(
                    $v['basis_points'],
                    "{$path}.basis_points",
                    1,
                    10000
                ),
                ThresholdUnit::BASIS_POINTS
            );
    }

    private function compileWeighted(
        array $v,
        string $path
    ): DecisionRule {
        ConfigInput::fields(
            $v,
            ['type', 'required_weight'],
            [],
            $path
        );

        return new WeightedRule(
            ConfigInput::integer(
                $v['required_weight'],
                "{$path}.required_weight"
            )
        );
    }

    private function compileComposite(
        array $v,
        string $path,
        int $depth
    ): DecisionRule {
        ConfigInput::fields(
            $v,
            ['type', 'operator', 'children'],
            [],
            $path
        );

        $operator = ConfigInput::enumeration(
            CompositeOperator::class,
            $v['operator'],
            "{$path}.operator"
        );

        $children = ConfigInput::list(
            $v['children'],
            "{$path}.children"
        );

        if (count($children) < 2) {
            throw new InvalidArgumentException(
                "{$path}: composite requires at least two child rules"
            );
        }

        $rules = [];

        foreach ($children as $i => $child) {
            $rules[] = $this->decision(
                $child,
                "{$path}.children[{$i}]",
                $depth + 1
            );
        }

        return new CompositeRule($operator, $rules);
    }

    private function assignment(
        mixed $input,
        string $path
    ): AssignmentConfig {
        $v = ConfigInput::object($input, $path);

        $type = ConfigInput::enumeration(
            AssignmentStrategy::class,
            $v['strategy'] ?? null,
            "{$path}.strategy"
        );

        return match ($type) {
            AssignmentStrategy::USER => $this->userAssignment($v, $path),

            AssignmentStrategy::ROLE => $this->namedAssignment($v, $path, 'ROLE'),

            AssignmentStrategy::GROUP => $this->namedAssignment($v, $path, 'GROUP'),

            AssignmentStrategy::HIERARCHY => $this->hierarchyAssignment($v, $path),

            AssignmentStrategy::DYNAMIC => $this->dynamicAssignment($v, $path),

            AssignmentStrategy::CONFIGURED => $this->configuredAssignment($v, $path),
        };
    }

    private function configuredAssignment(array $v, string $path): AssignmentConfig
    {
        ConfigInput::fields($v, ['strategy', 'positions'], [], $path);
        $positions = [];
        foreach (ConfigInput::list($v['positions'], "$path.positions") as $i => $raw) {
            $p = "$path.positions.$i";
            $position = ConfigInput::object($raw, $p);
            ConfigInput::fields($position, ['key', 'name', 'source'], ['required'], $p);
            if (! ConfigInput::boolean($position['required'] ?? true, "$p.required")) {
                throw new InvalidArgumentException("$p: configured positions must be required");
            }
            $positions[] = new SignatoryPosition(
                ConfigInput::identifier($position['key'], "$p.key"),
                ConfigInput::text($position['name'], "$p.name"),
                ConfigInput::text($position['source'], "$p.source"),
            );
        }

        return AssignmentConfig::configured($positions);
    }

    private function userAssignment(
        array $v,
        string $path
    ): AssignmentConfig {
        ConfigInput::fields(
            $v,
            ['strategy', 'user_ids'],
            [],
            $path
        );

        return AssignmentConfig::users(
            ConfigInput::list(
                $v['user_ids'],
                "{$path}.user_ids"
            )
        );
    }

    private function namedAssignment(
        array $v,
        string $path,
        string $type
    ): AssignmentConfig {
        ConfigInput::fields(
            $v,
            ['strategy', 'name'],
            [],
            $path
        );

        $name = ConfigInput::identifier(
            $v['name'],
            "{$path}.name"
        );

        return $type === 'ROLE'
            ? AssignmentConfig::role($name)
            : AssignmentConfig::group($name);
    }

    private function hierarchyAssignment(
        array $v,
        string $path
    ): AssignmentConfig {
        ConfigInput::fields(
            $v,
            ['strategy', 'level'],
            [],
            $path
        );

        return AssignmentConfig::managerAtLevel(
            ConfigInput::integer(
                $v['level'],
                "{$path}.level",
                1,
                32
            )
        );
    }

    private function dynamicAssignment(
        array $v,
        string $path
    ): AssignmentConfig {
        ConfigInput::fields(
            $v,
            ['strategy', 'key'],
            [],
            $path
        );

        $key = ConfigInput::identifier(
            $v['key'],
            "{$path}.key"
        );

        if (! in_array(
            $key,
            $this->registeredDynamicAssignmentKeys,
            true
        )) {
            throw new InvalidArgumentException(
                "{$path}: unregistered dynamic assignment resolver"
            );
        }

        return AssignmentConfig::dynamic($key);
    }

    private function rejection(
        mixed $input,
        string $path
    ): array {
        $result = [];

        foreach (
            ConfigInput::list($input, $path) as $i => $entry
        ) {
            $p = "{$path}[{$i}]";

            $v = ConfigInput::object($entry, $p);

            $type = ConfigInput::enumeration(
                RejectionPolicyType::class,
                $v['type'] ?? null,
                "{$p}.type"
            );

            switch ($type) {
                case RejectionPolicyType::ANY_REJECT:
                    ConfigInput::fields(
                        $v,
                        ['type'],
                        [],
                        $p
                    );

                    $result[] =
                        RejectionPolicyConfig::anyReject();
                    break;

                case RejectionPolicyType::QUORUM_IMPOSSIBLE:
                    ConfigInput::fields(
                        $v,
                        ['type'],
                        [],
                        $p
                    );

                    $result[] =
                        RejectionPolicyConfig::quorumImpossible();
                    break;

                case RejectionPolicyType::VETO:
                    ConfigInput::fields(
                        $v,
                        ['type', 'reviewer_ids'],
                        [],
                        $p
                    );

                    $result[] = RejectionPolicyConfig::veto(
                        ConfigInput::list(
                            $v['reviewer_ids'],
                            "{$p}.reviewer_ids"
                        )
                    );
                    break;

                case RejectionPolicyType::CUSTOM:
                    ConfigInput::fields(
                        $v,
                        ['type', 'key'],
                        [],
                        $p
                    );

                    $key = ConfigInput::identifier(
                        $v['key'],
                        "{$p}.key"
                    );

                    if (! in_array(
                        $key,
                        $this->registeredCustomRejectionKeys,
                        true
                    )) {
                        throw new InvalidArgumentException(
                            "{$p}: unregistered custom rejection policy"
                        );
                    }

                    $result[] =
                        RejectionPolicyConfig::custom($key);
                    break;
            }
        }

        return $result;
    }

    private function timeout(
        mixed $input,
        string $path
    ): TimeoutPolicy {
        $actions = [];

        foreach (
            ConfigInput::list($input, $path) as $i => $entry
        ) {
            $p = "{$path}[{$i}]";

            $v = ConfigInput::object($entry, $p);

            ConfigInput::fields(
                $v,
                ['id', 'type', 'after_seconds'],
                ['handler_key'],
                $p
            );

            $type = ConfigInput::enumeration(
                TimeoutActionType::class,
                $v['type'],
                "{$p}.type"
            );

            if (
                $type === TimeoutActionType::ESCALATE &&
                ! in_array(
                    $v['handler_key'] ?? null,
                    $this->registeredEscalationHandlers,
                    true
                )
            ) {
                throw new InvalidArgumentException(
                    "{$p}.handler_key: unregistered escalation handler"
                );
            }

            $actions[] = new TimeoutSchedule(
                id: ConfigInput::identifier(
                    $v['id'],
                    "{$p}.id"
                ),
                type: $type,
                afterSeconds: ConfigInput::integer(
                    $v['after_seconds'],
                    "{$p}.after_seconds"
                ),
                handlerKey: isset($v['handler_key'])
                    ? ConfigInput::identifier(
                        $v['handler_key'],
                        "{$p}.handler_key"
                    )
                    : null,
            );
        }

        return $actions === []
            ? TimeoutPolicy::disabled()
            : TimeoutPolicy::schedule($actions);
    }

    private function sod(
        mixed $input,
        string $stage,
        array $dependencies,
        string $path
    ): array {
        $result = [];
        $seen = [];

        foreach (
            ConfigInput::list($input, $path) as $i => $entry
        ) {
            $p = "{$path}[{$i}]";

            $v = ConfigInput::object($entry, $p);

            $type = ConfigInput::text(
                $v['type'] ?? null,
                "{$p}.type"
            );

            if (isset($seen[$type])) {
                throw new InvalidArgumentException(
                    "{$p}: duplicate SoD type {$type}"
                );
            }

            $seen[$type] = true;

            switch ($type) {
                case 'NO_SELF_APPROVAL':
                    ConfigInput::fields(
                        $v,
                        ['type'],
                        [],
                        $p
                    );

                    $result[] = new NoSelfApproval;
                    break;

                case 'MAKER_CHECKER':
                    ConfigInput::fields(
                        $v,
                        ['type'],
                        [],
                        $p
                    );

                    $result[] = new MakerChecker;
                    break;

                case 'DISTINCT_APPROVERS':
                    ConfigInput::fields(
                        $v,
                        ['type', 'minimum'],
                        [],
                        $p
                    );

                    $result[] = new DistinctApprovers(
                        ConfigInput::integer(
                            $v['minimum'],
                            "{$p}.minimum"
                        )
                    );
                    break;

                case 'CROSS_STAGE_DISTINCTNESS':
                    ConfigInput::fields(
                        $v,
                        ['type', 'prior_stages'],
                        [],
                        $p
                    );

                    $names = ConfigInput::list(
                        $v['prior_stages'],
                        "{$p}.prior_stages"
                    );

                    foreach ($names as $j => $name) {
                        ConfigInput::identifier(
                            $name,
                            "{$p}.prior_stages[{$j}]"
                        );

                        if (
                            ! isset($dependencies[$name]) ||
                            ! $this->isAncestor(
                                $name,
                                $stage,
                                $dependencies
                            )
                        ) {
                            throw new InvalidArgumentException(
                                "{$p}: {$name} must be an "
                                ."existing ancestor of {$stage}"
                            );
                        }
                    }

                    $result[] =
                        new CrossStageDistinctness($names);
                    break;

                case 'CONFLICTING_ROLES':
                    ConfigInput::fields(
                        $v,
                        ['type', 'pairs'],
                        [],
                        $p
                    );

                    $pairs = [];

                    foreach (
                        ConfigInput::list(
                            $v['pairs'],
                            "{$p}.pairs"
                        ) as $j => $pair
                    ) {
                        $q = "{$p}.pairs[{$j}]";

                        $pair = ConfigInput::object(
                            $pair,
                            $q
                        );

                        ConfigInput::fields(
                            $pair,
                            ['first', 'second'],
                            [],
                            $q
                        );

                        $pairs[] = new RoleConflict(
                            ConfigInput::identifier(
                                $pair['first'],
                                "{$q}.first"
                            ),
                            ConfigInput::identifier(
                                $pair['second'],
                                "{$q}.second"
                            )
                        );
                    }

                    $result[] = new ConflictingRoles($pairs);
                    break;

                default:
                    throw new InvalidArgumentException(
                        "{$p}.type: unsupported SoD constraint"
                    );
            }
        }

        return $result;
    }

    private function isAncestor(
        string $prior,
        string $current,
        array $dependencies
    ): bool {
        foreach (
            $dependencies[$current] ?? [] as $parent
        ) {
            if (
                $parent === $prior ||
                $this->isAncestor(
                    $prior,
                    $parent,
                    $dependencies
                )
            ) {
                return true;
            }
        }

        return false;
    }

    private function reviewHandler(
        mixed $value,
        AuthorizationPolicy $policy,
        string $path
    ): ?string {
        if (
            $policy->mode === AuthorizationMode::MANUAL
        ) {
            if ($value !== null) {
                throw new InvalidArgumentException(
                    "{$path}: MANUAL has no automated review handler"
                );
            }

            return null;
        }

        $v = ConfigInput::object($value, $path);

        ConfigInput::fields(
            $v,
            ['handler_key'],
            [],
            $path
        );

        $key = ConfigInput::identifier(
            $v['handler_key'],
            "{$path}.handler_key"
        );

        if (! in_array(
            $key,
            $this->registeredReviewHandlers,
            true
        )) {
            throw new InvalidArgumentException(
                "{$path}: unregistered review handler"
            );
        }

        return $key;
    }

    private function weights(
        mixed $source,
        ?AssignmentConfig $assignment,
        mixed $decisionSpec,
        string $path
    ): array {
        $v = ConfigInput::object($source, $path);

        $weighted = $this->containsWeightedSpec(
            $decisionSpec
        );

        if (! $weighted && $v !== []) {
            throw new InvalidArgumentException(
                "{$path}: weights only allowed "
                .'for WEIGHTED decisions'
            );
        }

        if (! $weighted) {
            return [];
        }

        // v1: Explicit user assignments only.
        if (
            $assignment?->strategy !==
            AssignmentStrategy::USER
        ) {
            throw new InvalidArgumentException(
                "{$path}: WEIGHTED requires "
                .'explicit USER assignment in v1'
            );
        }

        $weights = [];

        foreach ($v as $id => $weight) {
            $id = ConfigInput::text(
                $id,
                "{$path}.user_id"
            );

            $weights[$id] = ConfigInput::integer(
                $weight,
                "{$path}.{$id}",
                1,
                100000
            );
        }

        $ids = $assignment->userIds;

        if (
            count($ids) !== count($weights) ||
            array_diff(
                $ids,
                array_keys($weights)
            ) !== []
        ) {
            throw new InvalidArgumentException(
                "{$path}: weights must match "
                .'each assigned user exactly'
            );
        }

        return $weights;
    }

    private function containsWeightedSpec(
        mixed $spec
    ): bool {
        if (! is_array($spec)) {
            return false;
        }

        if (
            ($spec['type'] ?? null) === 'WEIGHTED'
        ) {
            return true;
        }

        foreach ($spec['children'] ?? [] as $child) {
            if ($this->containsWeightedSpec($child)) {
                return true;
            }
        }

        return false;
    }

    private function staticFeasibility(
        mixed $spec,
        ?AssignmentConfig $assignment,
        mixed $sod,
        array $weights,
        string $path
    ): void {
        if ($spec === null) {
            return;
        }

        $this->checkDecisionFeasibility(
            $spec,
            $assignment,
            $weights,
            "{$path}.decision"
        );

        if (
            $assignment?->strategy ===
            AssignmentStrategy::USER
        ) {
            foreach ($sod as $rule) {
                if (
                    ($rule['type'] ?? null) ===
                    'DISTINCT_APPROVERS' &&
                    $rule['minimum'] >
                    count($assignment->userIds)
                ) {
                    throw new InvalidArgumentException(
                        "{$path}.sod: distinct minimum "
                        .'exceeds explicit USER list'
                    );
                }
            }
        }
    }

    private function checkDecisionFeasibility(
        array $spec,
        ?AssignmentConfig $assignment,
        array $weights,
        string $path
    ): void {
        if (
            $assignment?->strategy ===
            AssignmentStrategy::USER
        ) {
            $count = count($assignment->userIds);

            if (
                ($spec['type'] ?? null) === 'THRESHOLD' &&
                isset($spec['count']) &&
                $spec['count'] > $count
            ) {
                throw new InvalidArgumentException(
                    "{$path}: count threshold exceeds "
                    .'explicit voter count'
                );
            }

            if (
                ($spec['type'] ?? null) === 'WEIGHTED' &&
                ($spec['required_weight'] ?? 0) >
                array_sum($weights)
            ) {
                throw new InvalidArgumentException(
                    "{$path}: weighted threshold exceeds "
                    .'available voting weight'
                );
            }
        }

        foreach (
            $spec['children'] ?? [] as $i => $child
        ) {
            $this->checkDecisionFeasibility(
                $child,
                $assignment,
                $weights,
                "{$path}.children[{$i}]"
            );
        }
    }
}
