<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use LogicException;
use Tetranyble\Approval\Application\Commands\SubmitApproval;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalSubjectQueries;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalPublicIdRepository;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalSubjectWorkspaceResolver;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Workspace\ApprovalWorkspaceContext;

/**
 * Host Eloquent-model convenience API. The host model MUST implement
 * ApprovalSubject and MUST provide approvalWorkflowKey().
 *
 * These methods call guarded application ports, not raw Eloquent relations.
 */
trait HasApprovals
{
    abstract public function approvalWorkflowKey(): string;

    public function approvalWorkspaceId(): string
    {
        return app(ApprovalSubjectWorkspaceResolver::class)->resolve($this);
    }

    public function approvalSubjectType(): string
    {
        return $this->getMorphClass();
    }

    public function approvalSubjectId(): string
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Approval subject must be persisted before approval');
        }

        return (string) $this->getKey();
    }

    public function submitForApproval(string $commandKey, string|int|null $actorId = null): ApprovalOperationResult
    {
        $actor = $this->approvalSubjectActor($actorId);
        $result = app(ApprovalApplication::class)->submit(new SubmitApproval(
            $this->approvalWorkspaceId(), $this->approvalWorkflowKey(),
            $this->approvalSubjectType(), $this->approvalSubjectId(), $actor, $commandKey,
        ));

        return $this->publicSubjectApprovalResult($result);
    }

    public function resubmitForApproval(string $commandKey, string|int|null $actorId = null): ApprovalOperationResult
    {
        $result = app(ApprovalSubjectApplication::class)->resubmit(
            $this, $this->approvalSubjectActor($actorId), $commandKey,
        );

        return $this->publicSubjectApprovalResult($result);
    }

    /** @return list<array<string, string|null>> */
    public function approvals(string|int|null $actorId = null, int $limit = 20): array
    {
        return app(ApprovalSubjectQueries::class)->history($this, $this->approvalSubjectActor($actorId), $limit);
    }

    public function latestApproval(string|int|null $actorId = null): ?array
    {
        return app(ApprovalSubjectQueries::class)->latest($this, $this->approvalSubjectActor($actorId));
    }

    public function approvalStatus(string|int|null $actorId = null): ?ApprovalRequestStatus
    {
        $latest = $this->latestApproval($actorId);

        return $latest === null ? null : ApprovalRequestStatus::from($latest['status']);
    }

    public function hasPendingApproval(string|int|null $actorId = null): bool
    {
        return app(ApprovalSubjectQueries::class)->hasPending($this, $this->approvalSubjectActor($actorId));
    }

    public function isApprovalAuthorized(string|int|null $actorId = null): bool
    {
        return app(ApprovalSubjectQueries::class)->isAuthorized($this, $this->approvalSubjectActor($actorId));
    }

    public function isApprovalRejected(string|int|null $actorId = null): bool
    {
        return $this->approvalStatus($actorId) === ApprovalRequestStatus::REJECTED;
    }

    public function isApprovalReturned(string|int|null $actorId = null): bool
    {
        return $this->approvalStatus($actorId) === ApprovalRequestStatus::RETURNED;
    }

    public function isApprovalDeferred(string|int|null $actorId = null): bool
    {
        return $this->approvalStatus($actorId) === ApprovalRequestStatus::DEFERRED;
    }

    public function isApprovalExpired(string|int|null $actorId = null): bool
    {
        return $this->approvalStatus($actorId) === ApprovalRequestStatus::EXPIRED;
    }

    public function isApprovalCancelled(string|int|null $actorId = null): bool
    {
        return $this->approvalStatus($actorId) === ApprovalRequestStatus::CANCELLED;
    }

    /** Explicit actors are trusted host inputs for jobs, never HTTP payload values. */
    private function approvalSubjectActor(string|int|null $actorId): string
    {
        app(ApprovalWorkspaceContext::class)->assertMatches($this->approvalWorkspaceId());
        $request = app(Request::class);
        if ($actorId !== null && $request->user() === null && auth()->user() === null && $request->route() === null && app()->runningInConsole()) {
            return HostReference::normalize($actorId);
        }
        $principal = app(ApprovalHttpContext::class)->principal($request);
        if (! hash_equals($principal->workspaceId, $this->approvalWorkspaceId()) ||
            ($actorId !== null && ! hash_equals($principal->actorId, HostReference::normalize($actorId)))) {
            throw new AuthorizationException('Approval subject actor or workspace does not match the authenticated context');
        }

        return $principal->actorId;
    }

    private function publicSubjectApprovalResult(ApprovalOperationResult $result): ApprovalOperationResult
    {
        return new ApprovalOperationResult(
            requestId: app(ApprovalPublicIdRepository::class)
                ->publicRequestUuid($this->approvalWorkspaceId(), $result->requestId)
                ?? throw new LogicException('Committed approval has no public ULID'),
            status: $result->status,
            replayed: $result->replayed,
            decisionRecorded: $result->decisionRecorded,
            reasonCode: $result->reasonCode,
        );
    }
}
