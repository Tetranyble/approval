<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tetranyble\Approval\Application\Commands\CastApprovalDecision;
use Tetranyble\Approval\Application\Commands\RequestApprovalRevision;
use Tetranyble\Approval\Application\DTO\ApprovalOperationResult;
use Tetranyble\Approval\Application\Identity\HostReference;
use Tetranyble\Approval\Application\Port\In\ApprovalActorEligibility;
use Tetranyble\Approval\Application\Port\In\ApprovalApplication;
use Tetranyble\Approval\Application\Port\In\ApprovalQueries;
use Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication;
use Tetranyble\Approval\Domain\Decision\Vote;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\DTO\ApprovalHttpPrincipal;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Resources\ApprovalPublicFields;
use Tetranyble\Approval\Infrastructure\Adapter\In\Http\Support\ApprovalHttpContext;

/** Authenticated direct-slot actions. Delegated actions use the explicit application command. */
trait HasApprovalActions
{
    abstract public function getApprovalActorId(): string|int;

    public function pendingApprovals(?string $before = null, int $limit = 20): array
    {
        $actor = $this->approvalActionPrincipal();
        $page = app(ApprovalQueries::class)->inbox($actor->workspaceId, $actor->actorId, $before, $limit);
        $page['items'] = array_map(ApprovalPublicFields::item(...), $page['items']);

        return $page;
    }

    /** The reference is the package's public approval identifier, never a host model ID. */
    public function canApprove(string $approvalReference, string $stageKey): bool
    {
        try {
            $actor = $this->approvalActionPrincipal();
            $requestId = app(ApprovalHttpContext::class)->internalRequestId($actor->workspaceId, $approvalReference);

            return app(ApprovalActorEligibility::class)->canApprove($actor->workspaceId, $requestId, $stageKey, $actor->actorId);
        } catch (AuthorizationException|NotFoundHttpException) {
            return false;
        }
    }

    public function approve(string $approvalReference, string $stageKey, string $commandKey): ApprovalOperationResult
    {
        return $this->castApprovalAction($approvalReference, $stageKey, Vote::APPROVE, $commandKey);
    }

    public function reject(string $approvalReference, string $stageKey, string $reason, string $commandKey): ApprovalOperationResult
    {
        return $this->castApprovalAction($approvalReference, $stageKey, Vote::REJECT, $commandKey, $reason);
    }

    public function returnApproval(string $approvalReference, string $stageKey, string $comment, string $commandKey): ApprovalOperationResult
    {
        return $this->requestApprovalRevision($approvalReference, $stageKey, $comment, $commandKey, RevisionDisposition::RETURNED);
    }

    public function deferApproval(string $approvalReference, string $stageKey, string $comment, string $commandKey): ApprovalOperationResult
    {
        return $this->requestApprovalRevision($approvalReference, $stageKey, $comment, $commandKey, RevisionDisposition::DEFERRED);
    }

    private function approvalActionPrincipal(): ApprovalHttpPrincipal
    {
        $actor = app(ApprovalHttpContext::class)->principal(app(Request::class));
        if (! hash_equals($actor->actorId, HostReference::normalize($this->getApprovalActorId()))) {
            throw new AuthorizationException('Cannot act as another approval actor');
        }

        return $actor;
    }

    private function castApprovalAction(string $reference, string $stage, Vote $vote, string $key, ?string $reason = null): ApprovalOperationResult
    {
        $actor = $this->approvalActionPrincipal();
        $context = app(ApprovalHttpContext::class);
        $result = app(ApprovalApplication::class)->castDecision(new CastApprovalDecision(
            $actor->workspaceId, $context->internalRequestId($actor->workspaceId, $reference),
            $stage, $actor->actorId, $actor->actorId, $vote, $key, $reason,
        ));

        return $this->publicApprovalResult($actor, $result);
    }

    private function requestApprovalRevision(string $reference, string $stage, string $comment, string $key, RevisionDisposition $disposition): ApprovalOperationResult
    {
        $actor = $this->approvalActionPrincipal();
        $context = app(ApprovalHttpContext::class);
        $result = app(ApprovalRevisionApplication::class)->requestRevision(new RequestApprovalRevision(
            $actor->workspaceId, $context->internalRequestId($actor->workspaceId, $reference),
            $stage, $actor->actorId, $disposition, $comment, $key,
        ));

        return $this->publicApprovalResult($actor, $result);
    }

    private function publicApprovalResult(ApprovalHttpPrincipal $actor, ApprovalOperationResult $result): ApprovalOperationResult
    {
        return new ApprovalOperationResult(
            requestId: app(ApprovalHttpContext::class)->publicRequestUuid($actor->workspaceId, $result->requestId),
            status: $result->status,
            replayed: $result->replayed,
            decisionRecorded: $result->decisionRecorded,
            reasonCode: $result->reasonCode,
        );
    }
}
