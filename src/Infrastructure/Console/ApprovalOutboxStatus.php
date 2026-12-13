<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;

class ApprovalOutboxStatus extends Command
{
    protected $signature = 'approval:outbox:status {--workspace= : Optional workspace scope}';

    protected $description = 'Show general outbox delivery counts (excluding timeout notifications)';

    public function handle(GeneralOutboxDeliveryRepository $repository, ApprovalClock $clock): int
    {
        $workspace = $this->option('workspace');
        $scope = is_string($workspace) && $workspace !== '' ? $workspace : null;
        $this->line(json_encode($repository->stats($clock->now(), $scope), JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
