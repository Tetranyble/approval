<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Tetranyble\Approval\Application\Port\In\ApprovalWorkflowSeeder;
use Tetranyble\Approval\Application\Port\Out\Persistence\ConcurrencyConflict;

class SeedApprovalWorkflows extends Command
{
    protected $signature = 'approval:seed {--sync : Retire omitted catalog-managed active workflows and activate declared versions}
        {--workspace= : Restrict the operation to one configured workspace}';

    protected $description = 'Publish configured approval workflow definitions without deleting history';

    public function handle(ApprovalWorkflowSeeder $seeder): int
    {
        if (config('approval.catalog.enabled', false) !== true) {
            $this->error('Approval workflow catalog is disabled. Enable approval.catalog.enabled first.');

            return self::FAILURE;
        }
        $workspaces = config('approval.catalog.workspaces', []);
        $actor = config('approval.catalog.actor_id', 'system:approval-seed');
        if (! is_array($workspaces) || ! is_string($actor)) {
            $this->error('Invalid approval catalog configuration.');

            return self::FAILURE;
        }
        $scope = $this->option('workspace');
        if ($scope !== null) {
            if (! is_string($scope) || ! array_key_exists($scope, $workspaces)) {
                $this->error('Workspace is not explicitly configured in the approval catalog.');

                return self::FAILURE;
            }
            $workspaces = [$scope => $workspaces[$scope]];
        }
        if ($workspaces === []) {
            $this->info('No catalog workspaces configured. Nothing to seed or detach.');

            return self::SUCCESS;
        }

        try {
            $result = $seeder->seed($workspaces, $actor, (bool) $this->option('sync'));
        } catch (DomainException|InvalidArgumentException|ConcurrencyConflict $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (QueryException) {
            $this->error('Catalog database operation failed. No changes from this run were committed.');

            return self::FAILURE;
        }
        $this->table(['Operation', 'Count'], array_map(
            static fn (string $key, int $count): array => [$key, $count],
            array_keys($result), array_values($result),
        ));

        return self::SUCCESS;
    }
}
