<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories;

use DomainException;
use Illuminate\Database\Query\Builder;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalQueryRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\DbGuard;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\Utc;

/** Workspace-isolated read projections; uses the same connection as the write repositories. */
class EloquentApprovalQueryRepository implements ApprovalQueryRepository
{
    private DbGuard $db;

    public function __construct(?string $connection = null)
    {
        $this->db = new DbGuard($connection);
    }

    public function find(string $workspaceId, string $requestId): ?array
    {
        $root = $this->db->connection()->table('approvals')
            ->where('workspace_id', $workspaceId)->where('request_id', $requestId)->first();
        if ($root === null || $root->workspace_id !== $workspaceId || $root->request_id !== $requestId) {
            return null;
        }
        $view = $this->summary($root);
        if ($root->predecessor_request_id !== null) {
            $previous = $this->db->connection()->table('approvals')->where('workspace_id', $workspaceId)
                ->where('request_id', $root->predecessor_request_id)->first(['uuid', 'workspace_id', 'request_id']);
            if ($previous !== null && $previous->workspace_id === $workspaceId && $previous->request_id === $root->predecessor_request_id) {
                $view['predecessor_uuid'] = $previous->uuid;
            }
        }
        $view['domain_revision'] = (int) $root->domain_revision;
        $view['storage_version'] = (int) $root->storage_version;
        $view['routing_facts'] = json_decode((string) $root->routing_facts, true, 512, JSON_THROW_ON_ERROR);
        $view['stages'] = $this->db->connection()->table('approval_stages')
            ->where('approval_id', $root->id)->orderBy('stage_key')->get()
            ->map(static fn ($row): array => [
                'uuid' => $row->uuid,
                'stage_key' => $row->stage_key,
                'status' => $row->status,
                'activated_at' => self::date($row->activated_at),
                'expiry_at' => self::date($row->expiry_at),
            ])->all();
        $view['decisions'] = $this->db->connection()->table('approval_votes')
            ->where('approval_id', $root->id)->orderBy('id')->get()
            ->map(static fn ($row): array => [
                'decision_id' => $row->decision_id,
                'uuid' => $row->uuid,
                'stage_key' => $row->stage_key,
                'principal_id' => $row->principal_id,
                'actor_id' => $row->actor_id,
                'vote' => $row->vote,
                'decided_at' => self::date($row->original_decided_at ?? $row->decided_at),
                'recorded_at' => self::date($row->decided_at),
                'retained' => $row->retained_from_decision_id !== null,
                'automatic' => (bool) $row->automatic,
                'delegated' => $row->delegation_evidence_id !== null,
                'reason_code' => $row->reason_code,
            ])->all();
        $view['exception_reviews'] = $this->db->connection()->table('approval_exception_reviews')
            ->where('approval_id', $root->id)->orderBy('id')->get()
            ->map(static fn ($row): array => [
                'stage_key' => $row->stage_key,
                'uuid' => $row->uuid,
                'rule_key' => $row->rule_key,
                'rule_version' => (int) $row->rule_version,
                'status' => $row->status,
                'reviewer_id' => $row->reviewer_id,
                'reviewed_at' => self::date($row->reviewed_at),
                'reason_code' => $row->review_reason_code,
            ])->all();

        return $view;
    }

    public function search(string $workspaceId, ?string $status, ?string $before, int $limit): array
    {
        $query = $this->db->connection()->table('approvals')
            ->select('*', 'id as cursor_id', 'uuid as cursor_uuid')
            ->where('workspace_id', $workspaceId)
            ->when($status !== null, static fn (Builder $q) => $q->where('status', $status));

        return $this->page($query, $before, $limit, 'id', static fn ($row): array => self::summary($row), 'approvals', $workspaceId);
    }

    public function inbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
    {
        $query = $this->db->connection()->table('approval_assignment_slots as slot')
            ->join('approval_assignments as assignment', function ($join): void {
                $join->on('assignment.approval_id', '=', 'slot.approval_id')
                    ->on('assignment.stage_key', '=', 'slot.stage_key');
            })
            ->join('approvals as request', 'request.id', '=', 'slot.approval_id')
            ->join('approval_stages as stage', function ($join): void {
                $join->on('stage.approval_id', '=', 'slot.approval_id')
                    ->on('stage.stage_key', '=', 'slot.stage_key');
            })
            ->where('request.workspace_id', $workspaceId)
            ->where('request.status', 'IN_PROGRESS')
            ->where('stage.status', 'ACTIVE')
            ->where('slot.principal_id', $actorId)
            ->whereNotExists(static function (Builder $q) use ($actorId): void {
                $q->selectRaw('1')->from('approval_votes as decision')
                    ->whereColumn('decision.approval_id', 'slot.approval_id')
                    ->whereColumn('decision.stage_key', 'slot.stage_key')
                    ->where(static function (Builder $q) use ($actorId): void {
                        $q->where('decision.principal_id', $actorId)
                            ->orWhere('decision.actor_id', $actorId);
                    });
            })
            ->select([
                'slot.id as cursor_id', 'slot.uuid as cursor_uuid', 'slot.uuid as uuid',
                'request.uuid as approval_uuid', 'request.workspace_id', 'slot.principal_id', 'slot.weight', 'slot.ordinal',
                'slot.stage_key', 'stage.activated_at', 'stage.expiry_at',
                'assignment.scope_key', 'assignment.business_ordered',
                'request.request_id', 'request.workflow_key', 'request.subject_type', 'request.subject_id',
            ]);

        return $this->page($query, $before, $limit, 'slot.id', static function ($row) use ($actorId): array {
            if ($row->principal_id !== $actorId) {
                throw new DomainException('Inbox projection contains a different principal');
            }

            return [
                'uuid' => $row->uuid,
                'approval_uuid' => $row->approval_uuid,
                'request_id' => $row->request_id,
                'workflow_key' => $row->workflow_key,
                'subject_type' => $row->subject_type,
                'subject_id' => $row->subject_id,
                'stage_key' => $row->stage_key,
                'principal_id' => $row->principal_id,
                'weight' => (int) $row->weight,
                'ordinal' => (int) $row->ordinal,
                'scope_key' => $row->scope_key,
                'business_ordered' => (bool) $row->business_ordered,
                'activated_at' => self::date($row->activated_at),
                'expiry_at' => self::date($row->expiry_at),
            ];
        }, 'approval_assignment_slots', $workspaceId);
    }

    public function exceptionCandidates(string $workspaceId, ?string $before, int $limit): array
    {
        $query = $this->db->connection()->table('approval_exception_reviews as task')
            ->join('approvals as request', 'request.id', '=', 'task.approval_id')
            ->join('approval_stages as stage', function ($join): void {
                $join->on('stage.approval_id', '=', 'task.approval_id')
                    ->on('stage.stage_key', '=', 'task.stage_key');
            })
            ->where('request.workspace_id', $workspaceId)
            ->where('request.status', 'IN_PROGRESS')
            ->where('stage.status', 'ACTIVE')
            ->where('task.status', 'PENDING')
            ->select([
                'task.id as cursor_id', 'task.uuid as cursor_uuid', 'task.uuid as uuid',
                'request.uuid as approval_uuid', 'task.stage_key', 'task.handler_key',
                'task.rule_key', 'task.rule_version', 'task.automation_reason',
                'task.requested_at', 'stage.expiry_at', 'request.workspace_id',
                'request.request_id', 'request.workflow_key', 'request.workflow_version_id',
                'request.subject_type', 'request.subject_id', 'request.requester_id', 'request.maker_id',
            ]);
        $page = $this->page($query, $before, $limit, 'task.id', static fn ($row): array => [
            'uuid' => $row->uuid,
            'approval_uuid' => $row->approval_uuid,
            'request_id' => $row->request_id,
            'workspace_id' => $row->workspace_id,
            'workflow_key' => $row->workflow_key,
            'workflow_version_id' => $row->workflow_version_id,
            'subject_type' => $row->subject_type,
            'subject_id' => $row->subject_id,
            'requester_id' => $row->requester_id,
            'maker_id' => $row->maker_id,
            'stage_key' => $row->stage_key,
            'handler_key' => $row->handler_key,
            'rule_key' => $row->rule_key,
            'rule_version' => (int) $row->rule_version,
            'automation_reason' => $row->automation_reason,
            'requested_at' => self::date($row->requested_at),
            'expiry_at' => self::date($row->expiry_at),
        ], 'approval_exception_reviews', $workspaceId, retainCursor: true);

        return $page;
    }

    public function history(string $workspaceId, string $requestId, ?string $before, int $limit): array
    {
        $query = $this->db->connection()->table('approval_audits as audit')
            ->join('approvals as request', 'request.id', '=', 'audit.approval_id')
            ->where('request.workspace_id', $workspaceId)
            ->where('request.request_id', $requestId)
            ->select('audit.id as cursor_id', 'audit.uuid as cursor_uuid', 'audit.uuid as uuid', 'audit.event_sequence', 'audit.event_type',
                'audit.occurred_at', 'audit.payload', 'request.workspace_id');

        return $this->page($query, $before, $limit, 'audit.id', static fn ($row): array => [
            'uuid' => $row->uuid,
            'sequence' => (int) $row->event_sequence,
            'event_type' => $row->event_type,
            'occurred_at' => self::date($row->occurred_at),
            'payload' => json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR),
        ], 'approval_audits', $workspaceId);
    }

    /** @return array{items:list<array<string,mixed>>,next_cursor:?string} */
    private function page(
        Builder $query,
        ?string $before,
        int $limit,
        string $cursorColumn,
        callable $map,
        string $cursorTable,
        string $workspaceId,
        bool $retainCursor = false,
    ): array {
        if ($before !== null) {
            // The public cursor is a ULID. Database IDs never leave the API.
            $cursorId = $this->db->connection()->table($cursorTable)
                ->where('workspace_id', $workspaceId)
                ->where('uuid', $before)
                ->first(['id', 'workspace_id', 'uuid']);
            if ($cursorId === null || $cursorId->workspace_id !== $workspaceId || $cursorId->uuid !== $before) {
                throw new \InvalidArgumentException('Cursor does not exist in workspace');
            }
            $query->where($cursorColumn, '<', $cursorId->id);
        }
        $query->orderByDesc($cursorColumn);
        $rows = $query->limit($limit + 1)->get();
        foreach ($rows as $row) {
            if ($row->workspace_id !== $workspaceId) {
                throw new DomainException('Read projection contains a foreign workspace');
            }
        }
        $more = $rows->count() > $limit;
        $items = [];
        $last = null;
        foreach ($rows->take($limit) as $row) {
            $last = (string) $row->cursor_uuid;
            $item = $map($row);
            if ($retainCursor) {
                $item['_cursor'] = $last;
            }
            $items[] = $item;
        }

        return ['items' => $items, 'next_cursor' => $more ? $last : null];
    }

    /** @return array<string,mixed> */
    private static function summary(object $row): array
    {
        return [
            'uuid' => $row->uuid,
            'request_id' => $row->request_id,
            'workspace_id' => $row->workspace_id,
            'workflow_key' => $row->workflow_key,
            'workflow_version_id' => $row->workflow_version_id,
            'subject_type' => $row->subject_type,
            'subject_id' => $row->subject_id,
            'requester_id' => $row->requester_id,
            'maker_id' => $row->maker_id,
            'status' => $row->status,
            'last_changed_at' => self::date($row->last_changed_at),
        ];
    }

    private static function date(mixed $value): ?string
    {
        return $value === null ? null : Utc::fromDb((string) $value)->format('Y-m-d\TH:i:s.uP');
    }
}
