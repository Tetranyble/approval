<?php

require dirname(__DIR__).'/vendor/autoload.php';

use Tetranyble\Approval\Domain\Routing\FlagCondition;
use Tetranyble\Approval\Domain\Routing\RoutingFacts;
use Tetranyble\Approval\Domain\Routing\RoutingSnapshot;
use Tetranyble\Approval\Domain\Routing\StageDefinition;
use Tetranyble\Approval\Domain\Routing\StageDependency;
use Tetranyble\Approval\Domain\Routing\StageState;
use Tetranyble\Approval\Domain\Routing\WorkflowGraph;
use Tetranyble\Approval\Domain\Routing\WorkflowRouter;

$graph = new WorkflowGraph([
    new StageDefinition('A'),
    new StageDefinition('B', [
        new StageDependency('A'),
    ]),
    new StageDefinition('C', [
        new StageDependency('B'),
    ]),
]);

$snapshot = new RoutingSnapshot([
    'A' => StageState::APPROVED,
    'B' => StageState::WAITING,
    'C' => StageState::WAITING,
]);

$transitions = (new WorkflowRouter)->plan(
    $graph,
    $snapshot,
    new RoutingFacts([])
);

// One transition: B -> ACTIVE

/**
 * Example B — Parallel workflow
 * Now suppose B and C both depend on A, but not on each other.
 */
$graph = new WorkflowGraph([
    new StageDefinition('A'),

    new StageDefinition('B', [
        new StageDependency('A'),
    ]),

    new StageDefinition('C', [
        new StageDependency('A'),
    ]),

    new StageDefinition('D', [
        new StageDependency('B'),
        new StageDependency('C'),
    ]),
]);
/**
 * If A is approved while B, C, and D are waiting, the router proposes:
 * B -> ACTIVE
 * C -> ACTIVE
 */
/* ------------------------------------* */
/**
 * Example C — Conditional workflow
 * Suppose high-risk transfers require a different review from low-risk transfers.
 */
$graph = new WorkflowGraph([
    new StageDefinition('A'),

    new StageDefinition(
        'HIGH_RISK_REVIEW',
        [new StageDependency('A')],
        new FlagCondition('highRisk', true),
    ),

    new StageDefinition(
        'LOW_RISK_REVIEW',
        [new StageDependency('A')],
        new FlagCondition('highRisk', false),
    ),

    new StageDefinition('FINAL', [
        new StageDependency(
            'HIGH_RISK_REVIEW',
            allowSkipped: true,
        ),
        new StageDependency(
            'LOW_RISK_REVIEW',
            allowSkipped: true,
        ),
    ]),
]);
