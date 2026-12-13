<?php

namespace Tetranyble\Approval\Application\Services;

use DateInterval;
use DateTimeImmutable;
use Tetranyble\Approval\Application\Configuration\CompiledWorkflow;
use Tetranyble\Approval\Application\Port\Out\Persistence\ApprovalTimeoutActionRepository;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\TimeoutActionRecord;
use Tetranyble\Approval\Domain\Request\ApprovalRequest;
use Tetranyble\Approval\Domain\Request\ApprovalRequestStatus;
use Tetranyble\Approval\Domain\Routing\StageState;

/** Must run after request insert/update, in the same transaction with the parent locked. */
readonly class ApprovalTimeoutRegistrar
{
    public function __construct(private ApprovalTimeoutActionRepository $actions) {}

    public function synchronize(ApprovalRequest $request, CompiledWorkflow $workflow, DateTimeImmutable $at): void
    {
        $active = [];
        if ($request->status() === ApprovalRequestStatus::IN_PROGRESS) {
            foreach ($request->stageStates() as $key => $state) {
                if ($state !== StageState::ACTIVE) {
                    continue;
                }
                $active[] = $key;
                $activatedAt = $request->stageActivatedAt($key)
                    ?? throw new \DomainException('Active stage is missing activation timestamp');
                foreach ($workflow->stage($key)->timeout->actions() as $scheduled) {
                    $this->actions->ensureScheduled(new TimeoutActionRecord(
                        $request->identity->workspaceId,
                        $request->identity->id,
                        $key,
                        $scheduled->id,
                        $scheduled->type,
                        $activatedAt->add(new DateInterval('PT'.$scheduled->afterSeconds.'S')),
                        $scheduled->handlerKey,
                    ));
                }
            }
        }
        foreach ($request->stageStates() as $key => $state) {
            if ($state === StageState::EXPIRED) {
                $this->actions->markExpiredStage(
                    $request->identity->workspaceId, $request->identity->id, $key, $at
                );
            }
        }
        $this->actions->cancelInactive(
            $request->identity->workspaceId, $request->identity->id, $active, $at
        );
    }
}
