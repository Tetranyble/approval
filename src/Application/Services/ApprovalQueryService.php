<?php

namespace Tetranyble\Approval\Application\Services;

use InvalidArgumentException;
use Tetranyble\Approval\Application\Identity\PublicUuid;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\Out\ApprovalReadAccessGuard;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalQueryRepository;
use Tetranyble\Approval\Domain\Request\ApprovalRequestIdentity;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;

readonly class ApprovalQueryService implements ApprovalQueries
{
    public function __construct(
        private ApprovalQueryRepository $queries,
        private ApprovalReadAccessGuard $access,
    ) {}

    public function find(string $workspaceId, string $requestId, string $actorId): ?array
    {
        $view = $this->queries->find($workspaceId, $requestId);
        if ($view === null) {
            return null;
        }
        $this->access->assertCanView(self::identity($view), $actorId);

        return $view;
    }

    public function search(string $workspaceId, string $actorId, ?string $status, ?string $before, int $limit): array
    {
        self::validatePage($before, $limit);
        if ($status !== null) {
            ApprovalRequestStatus::from($status);
        }
        $this->access->assertCanList($workspaceId, $actorId);

        return $this->queries->search($workspaceId, $status, $before, $limit);
    }

    public function inbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
    {
        self::validatePage($before, $limit);
        $this->access->assertCanViewInbox($workspaceId, $actorId);

        return $this->queries->inbox($workspaceId, $actorId, $before, $limit);
    }

    public function exceptionInbox(string $workspaceId, string $actorId, ?string $before, int $limit): array
    {
        self::validatePage($before, $limit);
        $this->access->assertCanViewInbox($workspaceId, $actorId);

        // Scan a bounded number of candidate rows; never return unauthorized tasks,
        // total counts of hidden rows, or their underlying subject identifiers.
        $candidates = $this->queries->exceptionCandidates($workspaceId, $before, min(500, max(100, $limit * 5)));
        $visible = [];
        $lastScanned = null;
        $scanned = 0;
        foreach ($candidates['items'] as $candidate) {
            $lastScanned = $candidate['_cursor'];
            $scanned++;
            if ($this->access->canViewExceptionTask(
                self::identity($candidate),
                $candidate['stage_key'],
                $candidate['handler_key'],
                $candidate['rule_key'],
                $candidate['rule_version'],
                $actorId,
            )) {
                unset($candidate['_cursor']);
                $visible[] = $candidate;
            }
            if (count($visible) === $limit) {
                break;
            }
        }
        $more = $scanned < count($candidates['items']) || $candidates['next_cursor'] !== null;

        return ['items' => $visible, 'next_cursor' => $more ? $lastScanned : null];
    }

    public function history(string $workspaceId, string $requestId, string $actorId, ?string $before, int $limit): ?array
    {
        self::validatePage($before, $limit);
        $view = $this->queries->find($workspaceId, $requestId);
        if ($view === null) {
            return null;
        }
        $this->access->assertCanViewHistory(self::identity($view), $actorId);

        return $this->queries->history($workspaceId, $requestId, $before, $limit);
    }

    /** @param array<string,mixed> $item */
    private static function identity(array $item): ApprovalRequestIdentity
    {
        return new ApprovalRequestIdentity(
            id: $item['request_id'],
            workspaceId: $item['workspace_id'],
            workflowKey: $item['workflow_key'],
            workflowVersionId: $item['workflow_version_id'],
            subjectType: $item['subject_type'],
            subjectId: $item['subject_id'],
            requesterId: $item['requester_id'],
            makerId: $item['maker_id'],
        );
    }

    private static function validatePage(?string $before, int $limit): void
    {
        if ($limit < 1 || $limit > 100 || ($before !== null && ! PublicUuid::valid($before))) {
            throw new InvalidArgumentException('Invalid page size or cursor');
        }
    }
}
