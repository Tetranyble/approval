<?php

namespace Tetranyble\Approval\Application\Services;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Configuration\ConfigInput;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;
use Tetranyble\Approval\Application\Configuration\WorkflowDefinition;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowSeeder;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTransactionManager;
use Tetranyble\Approval\Application\Port\Out\Persistence\WorkflowSeedRepository;

readonly class ApprovalWorkflowSeedService implements ApprovalWorkflowSeeder
{
    public function __construct(
        private WorkflowSeedRepository $repository,
        private ApprovalTransactionManager $transactions,
        private WorkflowCompiler $compiler,
        private ApprovalClock $clock,
    ) {}

    public function seed(array $workspaces, string $actorId, bool $sync = false): array
    {
        if (trim($actorId) === '' || strlen($actorId) > 100) {
            throw new InvalidArgumentException('Catalog actor ID must contain 1 to 100 bytes');
        }

        // Compile the entire catalog before changing any database record.
        $catalog = [];
        foreach ($workspaces as $workspace => $definitions) {
            $workspaceId = (string) $workspace;
            if (trim($workspaceId) === '' || strlen($workspaceId) > 191) {
                throw new InvalidArgumentException('Invalid catalog workspace ID');
            }
            $catalog[$workspaceId] = [];
            foreach (ConfigInput::list($definitions, 'catalog.definitions') as $data) {
                $data = ConfigInput::object($data, 'catalog.definition');
                if (array_key_exists('workspace_id', $data)) {
                    throw new InvalidArgumentException('Catalog definitions inherit workspace_id from their workspace key');
                }
                $definition = WorkflowDefinition::fromArray(['workspace_id' => $workspaceId, ...$data]);
                if (strlen($definition->versionId) > 100) {
                    throw new InvalidArgumentException('Catalog version ID exceeds 100 bytes');
                }
                if (isset($catalog[$workspaceId][$definition->workflowKey])) {
                    throw new InvalidArgumentException('Only one version per workflow key may be declared in a workspace catalog');
                }
                $this->compiler->compile($definition);
                $catalog[$workspaceId][$definition->workflowKey] = $definition;
            }
        }
        ksort($catalog, SORT_STRING);

        return $this->transactions->transaction(function () use ($catalog, $actorId, $sync): array {
            $result = ['published' => 0, 'activated' => 0, 'unchanged' => 0, 'retained' => 0, 'detached' => 0];
            $at = $this->clock->now();
            foreach ($catalog as $workspace => $definitions) {
                $workspaceId = (string) $workspace;
                $keys = array_keys($definitions);
                if ($sync) {
                    $keys = array_values(array_unique([...$keys, ...$this->repository->activeKeys($workspaceId)]));
                }
                sort($keys, SORT_STRING);
                foreach ($keys as $key) {
                    if (isset($definitions[$key])) {
                        $outcome = $this->repository->seedVersion($definitions[$key], $sync, $actorId, $at);
                        $result[$outcome]++;
                    } elseif ($this->repository->detachSeeded($workspaceId, $key, $actorId, $at)) {
                        $result['detached']++;
                    }
                }
            }

            return $result;
        });
    }
}
