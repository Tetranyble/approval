<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use Illuminate\Console\Command;
use Tetranyble\Approval\Application\Services\ApprovalTimeoutDeliveryWorker;

class DeliverApprovalTimeouts extends Command
{
    protected $signature = 'approval:timeouts:deliver {--limit=50 : Maximum outbound timeout messages to claim}';

    protected $description = 'Deliver timeout reminder and escalation intents from the transactional outbox';

    public function handle(ApprovalTimeoutDeliveryWorker $worker): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 1000) {
            $this->error('--limit must be between 1 and 1000');

            return self::INVALID;
        }
        $result = $worker->deliver($limit);
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
