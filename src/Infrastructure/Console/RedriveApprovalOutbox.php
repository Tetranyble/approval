<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Application\Port\Out\Persistence\GeneralOutboxDeliveryRepository;

class RedriveApprovalOutbox extends Command
{
    protected $signature = 'approval:outbox:redrive {workspace} {uuid} {--operator= : Operator identity (required)} {--reason= : Reason for redrive (required)}';

    protected $description = 'Audited redrive of a dead general outbox event by its public ULID';

    public function handle(GeneralOutboxDeliveryRepository $repository, ApprovalClock $clock): int
    {
        $operator = $this->option('operator');
        $reason = $this->option('reason');
        if (! is_string($operator) || trim($operator) === '' || ! is_string($reason) || trim($reason) === '') {
            $this->error('--operator and --reason are required');

            return self::INVALID;
        }
        $redriven = $repository->redrive(
            (string) $this->argument('workspace'),
            (string) $this->argument('uuid'),
            $operator,
            $reason,
            $clock->now(),
        );
        $this->line($redriven ? 'Requeued dead event' : 'Event is unavailable or not dead');

        return $redriven ? self::SUCCESS : self::FAILURE;
    }
}
