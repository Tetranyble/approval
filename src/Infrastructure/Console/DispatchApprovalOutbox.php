<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Tetranyble\Approval\Application\Services\ApprovalGeneralOutboxDispatcher;

class DispatchApprovalOutbox extends Command
{
    protected $signature = 'approval:outbox:dispatch {--limit=100 : Maximum general events to deliver}';

    protected $description = 'Publish approval lifecycle events through the registered durable transport';

    public function handle(ApprovalGeneralOutboxDispatcher $dispatcher): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('--limit must be between 1 and 1000');

            return self::INVALID;
        }
        $report = $dispatcher->dispatch($limit);
        $this->line(json_encode($report, JSON_THROW_ON_ERROR));

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
