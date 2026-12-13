<?php

namespace Tetranyble\Approval\Infrastructure\Console;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\Port\Out\ApprovalClock;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;
use Throwable;

/** Privileged, read-only operational snapshot. No identities, payloads or error text. */
class ApprovalStatus extends Command
{
    protected $signature = 'approval:status {--workspace= : Optional workspace scope} {--json : Print machine-readable counts} {--fail-on-dead : Return failure when dead deliveries exist}';

    protected $description = 'Inspect approval backlog, deadlines and delivery health';

    public function handle(ApprovalClock $clock): int
    {
        $workspace = $this->option('workspace');
        if ($workspace !== null && (! is_string($workspace) || trim($workspace) === '' || strlen($workspace) > 191)) {
            $this->error('Invalid workspace scope');

            return self::INVALID;
        }
        try {
            $now = $clock->now();
            $db = DB::connection(config('approval.persistence_connection'));
            $scope = static function (string $table) use ($db, $workspace): Builder {
                $query = $db->table($table)->useWritePdo();
                if ($workspace !== null) {
                    $query->where('workspace_id', $workspace);
                }

                return $query;
            };
            $at = Utc::toDb($now);
            $activeStages = $db->table('approval_stages as stage')->useWritePdo()
                ->join('approvals as request', function ($join): void {
                    $join->on('request.id', '=', 'stage.approval_id')->on('request.workspace_id', '=', 'stage.workspace_id');
                })
                ->where('request.status', 'IN_PROGRESS')->where('stage.status', 'ACTIVE');
            if ($workspace !== null) {
                $activeStages->where('stage.workspace_id', $workspace);
            }
            $timeout = $scope('approval_timeout_actions')->where('status', 'PENDING');
            $general = $scope('approval_outbox')->where('event_type', 'not like', 'APPROVAL_TIMEOUT%');
            $delivery = $scope('approval_outbox')->whereIn('event_type', ['APPROVAL_TIMEOUT_REMIND', 'APPROVAL_TIMEOUT_ESCALATE']);
            $business = $scope('approval_business_executions');
            $unprojected = $db->table('approval_outbox as event')->useWritePdo()
                ->join('approvals as request', function ($join): void {
                    $join->on('request.request_id', '=', 'event.aggregate_id')->on('request.workspace_id', '=', 'event.workspace_id');
                })
                ->where('event.event_type', 'REQUEST_AUTHORIZED')->where('request.status', 'AUTHORIZED')
                ->whereNotExists(static function (Builder $query): void {
                    $query->selectRaw('1')->from('approval_business_executions as execution')
                        ->whereColumn('execution.outbox_message_id', 'event.id');
                });
            if ($workspace !== null) {
                $unprojected->where('event.workspace_id', $workspace);
            }
            $counts = [
                'approvals_in_progress' => $scope('approvals')->where('status', 'IN_PROGRESS')->count(),
                'active_stages' => (clone $activeStages)->count(),
                'overdue_active_stages' => (clone $activeStages)->where('stage.expiry_at', '<=', $at)->count(),
                'timeout_actions_pending' => (clone $timeout)->count(),
                'timeout_actions_due' => (clone $timeout)->where('due_at', '<=', $at)->count(),
                ...$this->deliveryCounts('general_outbox', $general, $now),
                ...$this->deliveryCounts('timeout_delivery', $delivery, $now),
                'business_unprojected' => $unprojected->count(),
                'business_pending' => (clone $business)->where('status', 'PENDING')->count(),
                'business_due' => (clone $business)->where('status', 'PENDING')->where('available_at', '<=', $at)
                    ->where(static fn (Builder $query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', $at))->count(),
                'business_expired_leases' => (clone $business)->where('status', 'PENDING')->where('locked_until', '<=', $at)->count(),
                'business_dead' => (clone $business)->where('status', 'DEAD')->count(),
            ];
        } catch (Throwable) {
            $this->error('Approval status inspection failed. Run approval:diagnose and check database access.');

            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->line(json_encode($counts, JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Metric', 'Count'], array_map(static fn ($key, $value): array => [$key, $value], array_keys($counts), array_values($counts)));
        }

        return $this->option('fail-on-dead') && ($counts['general_outbox_dead'] + $counts['timeout_delivery_dead'] + $counts['business_dead']) > 0
            ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string, int> */
    private function deliveryCounts(string $prefix, Builder $scope, DateTimeImmutable $now): array
    {
        $at = Utc::toDb($now);
        $pending = (clone $scope)->whereNull('published_at')->whereNull('failed_at');

        return [
            $prefix.'_pending' => (clone $pending)->count(),
            $prefix.'_due' => (clone $pending)
                ->where(static fn (Builder $query) => $query->whereNull('available_at')->orWhere('available_at', '<=', $at))
                ->where(static fn (Builder $query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', $at))->count(),
            $prefix.'_expired_leases' => (clone $pending)->where('locked_until', '<=', $at)->count(),
            $prefix.'_dead' => (clone $scope)->whereNull('published_at')->whereNotNull('failed_at')->count(),
        ];
    }
}
