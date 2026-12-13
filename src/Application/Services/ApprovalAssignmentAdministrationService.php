<?php

namespace Tetranyble\Approval\Application\Services;

use DomainException;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\In\ApprovalAssignmentAdministration;
use Tetranyble\Approval\Application\Port\Out\ApprovalActorDirectory;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\ManagedAssignmentRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowAdministrationRepository;
use Tetranyble\Approval\Application\Port\Out\WorkflowAdministrationGuard;
use Tetranyble\Approval\Domain\Assignment\AssignmentStrategy;

readonly class ApprovalAssignmentAdministrationService implements ApprovalAssignmentAdministration
{
    public function __construct(
        private WorkflowAdministrationRepository $workflows,
        private ManagedAssignmentRepository $assignments,
        private WorkflowCompiler $compiler,
        private WorkflowAdministrationGuard $guard,
        private ApprovalActorDirectory $directory,
        private ApprovalTransactionManager $transactions,
        private ApprovalClock $clock,
    ) {}

    public function positions(string $workspaceId, string $actorId, string $workflowReference, string $stageKey): array
    {
        [$version, $config] = $this->definition($workspaceId, $actorId, $workflowReference, $stageKey, 'READ_ASSIGNMENTS');

        if (! $version->isCurrent) {
            throw new DomainException('Workflow is not current');
        }

        return $this->view($config->positions, $this->assignments->current($workspaceId, $version->workflowKey, $stageKey));
    }

    public function sync(string $workspaceId, string $actorId, string $workflowReference, string $stageKey, array $assignments, int $expectedRevision): array
    {
        if ($expectedRevision < 0 || ! array_is_list($assignments)) {
            throw new InvalidArgumentException('Invalid assignment revision or list');
        }

        return $this->transactions->transaction(function () use ($workspaceId, $actorId, $workflowReference, $stageKey, $assignments, $expectedRevision): array {
            [$version, $config] = $this->definition($workspaceId, $actorId, $workflowReference, $stageKey, 'MANAGE_ASSIGNMENTS');
            $managed = [];
            foreach ($config->positions as $position) {
                if ($position->source === 'MANAGED') {
                    $managed[$position->key] = true;
                }
            }
            $actors = [];
            foreach ($assignments as $assignment) {
                if (! is_array($assignment)) {
                    throw new InvalidArgumentException('Invalid assignment entry');
                }
                $key = $assignment['position_key'] ?? null;
                if (! is_string($key) || ! isset($managed[$key]) || isset($actors[$key])) {
                    throw new InvalidArgumentException('Unknown, request-selected or repeated position');
                }
                $reference = HostReference::normalize($assignment['actor_id'] ?? null);
                $this->directory->assertAssignable($workspaceId, $reference);
                $actors[$key] = $reference;
            }
            ksort($actors, SORT_STRING);
            $state = $this->assignments->replace($workspaceId, $version->workflowKey, $version->versionId, $stageKey, $actors, $expectedRevision, $actorId, $this->clock->now());

            return $this->view($config->positions, $state);
        });
    }

    public function history(string $workspaceId, string $actorId, string $workflowReference, string $stageKey, int $limit = 50): array
    {
        [$version] = $this->definition($workspaceId, $actorId, $workflowReference, $stageKey, 'READ_ASSIGNMENTS');
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Invalid history limit');
        }

        return $this->assignments->history($workspaceId, $version->workflowKey, $stageKey, $limit);
    }

    private function definition(string $workspaceId, string $actorId, string $reference, string $stageKey, string $operation): array
    {
        $this->guard->assertCanManage($workspaceId, $actorId, $operation);
        $version = $this->workflows->findVersion($workspaceId, $reference) ?? throw new DomainException('Workflow version not found');
        $this->guard->assertCanManage($workspaceId, $actorId, $operation, $version->workflowKey);
        $definition = WorkflowDefinition::fromArray($version->definition);
        if ($definition->workspaceId !== $workspaceId || $definition->workflowKey !== $version->workflowKey || $definition->versionId !== $version->versionId || ! hash_equals($version->contentHash, $definition->contentHash)) {
            throw new DomainException('Invalid workflow definition identity');
        }
        $config = $this->compiler->compile($definition)->stage($stageKey)->assignment;
        if ($config?->strategy !== AssignmentStrategy::CONFIGURED) {
            throw new DomainException('Stage has no managed signatory positions');
        }

        return [$version, $config];
    }

    private function view(array $positions, array $state): array
    {
        return [
            'uuid' => $state['uuid'],
            'revision' => $state['revision'],
            'positions' => array_map(static fn ($position): array => [
                'key' => $position->key,
                'name' => $position->name,
                'source' => $position->source,
                'required' => true,
                'actor_id' => $position->source === 'MANAGED' ? ($state['actors'][$position->key] ?? null) : null,
            ], $positions),
        ];
    }
}
