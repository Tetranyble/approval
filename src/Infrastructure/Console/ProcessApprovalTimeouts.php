<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutProcessor;

class ProcessApprovalTimeouts extends Command
{
    protected $signature = 'approval:timeouts:process {--limit=100 : Maximum pending rows to inspect}';

    protected $description = 'Schedule due approval reminders/escalations and expire overdue stages';

    public function handle(ApprovalTimeoutProcessor $processor): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('--limit must be between 1 and 1000');

            return self::INVALID;
        }
        $result = $processor->processDue($limit);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
