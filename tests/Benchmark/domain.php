<?php

use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Domain\Assignment\AssignmentConfig;
use Tetranyble\Approval\Domain\Assignment\AssignmentContext;
use Tetranyble\Approval\Domain\Assignment\AssignmentEngine;
use Tetranyble\Approval\Domain\Assignment\DirectorySnapshot;
use Tetranyble\Approval\Domain\Assignment\Person;
use Tetranyble\Approval\Domain\Assignment\Resolvers\DynamicResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\GroupResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\HierarchyResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\RoleResolver;
use Tetranyble\Approval\Domain\Assignment\Resolvers\UserResolver;
use Tetranyble\Approval\Domain\Assignment\ScopeMembership;
use Tetranyble\Approval\Domain\Decision\DecisionContext;
use Tetranyble\Approval\Domain\Decision\DecisionStatus;
use Tetranyble\Approval\Domain\Decision\Rules\ThresholdRule;
use Tetranyble\Approval\Domain\Decision\Rules\WeightedRule;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Delegation\AuthorityEvidence;
use Tetranyble\Approval\Domain\Delegation\DelegationContext;
use Tetranyble\Approval\Domain\Delegation\DelegationEvaluator;
use Tetranyble\Approval\Domain\Delegation\DelegationMode;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\RoutingSnapshot;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Routing\WorkflowRouter;
use Tetranyble\Approval\Tests\Benchmark\Support\BenchmarkReport;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$samples = BenchmarkReport::integer('BENCHMARK_SAMPLES', 50, 5, 1000);
$iterations = BenchmarkReport::integer('BENCHMARK_ITERATIONS', 10, 1, 1000);
$report = new BenchmarkReport([...BenchmarkReport::environment(), 'suite' => 'domain', 'database' => null,
    'warmup_batches' => 3, 'samples_per_case' => $samples, 'iterations_per_batch' => $iterations]);
$now = new DateTimeImmutable('2026-01-01T12:00:00Z');

$run = static function (string $name, int $size, callable $operation, callable $verify) use ($report, $samples, $iterations): void {
    $batch = static function () use ($operation, $iterations): mixed {
        $result = null;
        for ($i = 0; $i < $iterations; $i++) {
            $result = $operation();
        }

        return $result;
    };
    $check = static function ($result) use ($verify, $iterations): int {
        if (! $verify($result)) {
            throw new RuntimeException('Unexpected domain benchmark result');
        }

        return $iterations;
    };
    for ($i = 0; $i < 3; $i++) {
        $check($batch());
    }
    $rows = [];
    for ($i = 0; $i < $samples; $i++) {
        $rows[] = BenchmarkReport::sample(static fn () => null, $batch, $check);
    }
    $report->add($name, ['size' => $size, 'iterations_per_batch' => $iterations], $rows);
};

foreach ([10, 100, 500] as $size) {
    $stages = [];
    $states = [];
    for ($i = 0; $i < $size; $i++) {
        $key = 'STAGE_'.$i;
        $stages[] = ['key' => $key, 'depends_on' => $i === 0 ? [] : [['stage' => 'STAGE_'.($i - 1)]],
            'authorization' => ['mode' => 'MANUAL'], 'decision' => ['type' => 'ANY_ONE'],
            'assignment' => ['strategy' => 'USER', 'user_ids' => ['alice']], 'coordination' => 'SEQUENTIAL',
            'rejection' => [['type' => 'ANY_REJECT']], 'timeout' => [], 'delegation' => 'DISABLED', 'sod' => []];
        $states[$key] = $i < $size - 1 ? StageState::APPROVED : StageState::WAITING;
    }
    $raw = ['workspace_id' => 'benchmark', 'workflow_key' => 'BENCHMARK', 'version_id' => 'v1', 'stages' => $stages];
    $compiler = new WorkflowCompiler;
    $run('workflow.compile.chain', $size, static fn () => $compiler->compile(WorkflowDefinition::fromArray($raw)),
        static fn ($compiled) => count($compiled->stages()) === $size);
    $graph = $compiler->compile(WorkflowDefinition::fromArray($raw))->graph;
    $snapshot = new RoutingSnapshot($states);
    $facts = new RoutingFacts([]);
    $router = new WorkflowRouter;
    $run('workflow.route.chain', $size, static fn () => $router->plan($graph, $snapshot, $facts),
        static fn ($result) => count($result) === 1 && $result[0]->to === StageState::ACTIVE);
}

foreach ([10, 100, 1000, 10000] as $size) {
    $weights = $votes = [];
    $people = [new Person('delegate', 'benchmark', true)];
    $evidence = [];
    for ($i = 0; $i < $size; $i++) {
        $id = 'actor-'.$i;
        $weights[$id] = 2;
        if ($i < intdiv($size, 2)) {
            $votes[$id] = Vote::APPROVE;
        }
        $people[] = new Person($id, 'benchmark', true, roles: [new ScopeMembership('reviewer', 'scope')]);
        $evidence[] = new AuthorityEvidence('grant-'.$i, DelegationMode::EXPLICIT, 'benchmark', 'scope', 'BENCHMARK',
            'REVIEW', $id, 'delegate', 'admin', $now->modify('-1 day'), $now->modify('+1 day'));
    }
    $context = new DecisionContext($weights, $votes);
    $threshold = new ThresholdRule(intdiv($size, 2) + 1);
    $weighted = new WeightedRule($size + 1);
    $run('committee.threshold', $size, static fn () => $threshold->evaluate($context), static fn ($result) => $result === DecisionStatus::PENDING);
    $run('committee.weighted', $size, static fn () => $weighted->evaluate($context), static fn ($result) => $result === DecisionStatus::PENDING);
    $directory = new DirectorySnapshot('benchmark', $people);
    $assignment = new AssignmentEngine([new UserResolver, new RoleResolver, new GroupResolver, new HierarchyResolver, new DynamicResolver([])]);
    $assignmentContext = new AssignmentContext('benchmark', 'scope', 'maker', $now);
    $role = AssignmentConfig::role('reviewer');
    $run('assignment.role', $size, static fn () => $assignment->resolve($role, $assignmentContext, $directory),
        static fn ($result) => count($result->userIds) === $size);
    $principals = array_keys($weights);
    $delegation = new DelegationContext('benchmark', 'scope', 'BENCHMARK', 'REVIEW', 'stage-1', $now, $principals, $principals, []);
    $evaluator = new DelegationEvaluator;
    $principal = 'actor-'.($size - 1);
    $run('delegation.evidence_scan', $size, static fn () => $evaluator->assess(DelegationMode::EXPLICIT, $delegation, $directory, $evidence, $principal, 'delegate'),
        static fn ($result) => $result->permitted && $result->authorityEvidenceId === 'grant-'.($size - 1));
}

$report->write(getenv('BENCHMARK_OUTPUT') ?: 'benchmark-domain.json');
