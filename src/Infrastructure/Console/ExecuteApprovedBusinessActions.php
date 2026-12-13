<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Tetranyble\Approval\Application\Services\ApprovalBusinessExecutionWorker;

class ExecuteApprovedBusinessActions extends Command
{
    protected $signature = 'approval:business:execute {--limit=100 : Maximum approvals to project and execute}';

    protected $description = 'Execute authorized business actions via durable at-least-once delivery';

    public function handle(ApprovalBusinessExecutionWorker $worker): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('--limit must be between 1 and 1000');

            return self::INVALID;
        }
        $result = $worker->process($limit);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
