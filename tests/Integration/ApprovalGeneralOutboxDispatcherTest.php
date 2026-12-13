<?php

namespace Tetranyble\Approval\Tests\Integration;

use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;
use Tetranyble\Approval\Application\Port\Out\ApprovalEventPublisher;
use Tetranyble\Approval\Application\Services\ApprovalGeneralOutboxDispatcher;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\ApprovalOutboxMessage;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentBusinessExecutionRepository;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentGeneralOutboxDeliveryRepository;
use Tetranyble\Approval\Tests\TestCase;

/** Uses real Eloquent models and database transactions; only the transport is a test double. */
class ApprovalGeneralOutboxDispatcherTest extends TestCase
{
    use RefreshDatabase;

    private ApplicationTestClock $clock;

    private EloquentGeneralOutboxDeliveryRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new ApplicationTestClock(new DateTimeImmutable('2026-12-13T12:00:00Z'));
        $this->repository = new EloquentGeneralOutboxDeliveryRepository;
    }

    private function publisher(): ApprovalEventPublisher
    {
        return new class implements ApprovalEventPublisher
        {
            /** @var list<ApprovalOutboxEvent> */
            public array $received = [];

            public int $failuresRemaining = 0;

            public function publish(ApprovalOutboxEvent $event): void
            {
                if ($this->failuresRemaining-- > 0) {
                    throw new \RuntimeException('Transport temporarily unavailable');
                }
                $this->received[] = $event;
            }
        };
    }

    private function worker(ApprovalEventPublisher $publisher, int $maxAttempts = 8): ApprovalGeneralOutboxDispatcher
    {
        return new ApprovalGeneralOutboxDispatcher(
            $this->repository, $this->clock, $publisher,
            maxAttempts: $maxAttempts, baseRetrySeconds: 60, leaseSeconds: 120,
        );
    }

    private function event(string $eventType = 'REQUEST_SUBMITTED', string $workspace = 'workspace-1'): ApprovalOutboxMessage
    {
        $request = Approval::factory()->create(['workspace_id' => $workspace]);

        return ApprovalOutboxMessage::factory()->forApproval($request)->create([
            'event_type' => $eventType,
            'payload' => ['request_id' => $request->request_id, 'sequence' => 1],
        ]);
    }

    public function test_general_events_publish_once_and_timeout_intents_remain_reserved(): void
    {
        $event = $this->event();
        $reminder = $this->event('APPROVAL_TIMEOUT_REMIND');
        $escalation = $this->event('APPROVAL_TIMEOUT_ESCALATE');
        $publisher = $this->publisher();
        $worker = $this->worker($publisher);

        self::assertSame(1, $worker->dispatch()['published']);
        self::assertSame(0, $worker->dispatch()['published']);
        self::assertCount(1, $publisher->received);
        self::assertSame($event->uuid, $publisher->received[0]->uuid);
        self::assertSame($event->workspace_id, $publisher->received[0]->workspaceId);
        self::assertSame($event->idempotency_key, $publisher->received[0]->idempotencyKey);
        self::assertNotNull($event->fresh()->published_at);
        self::assertSame('SENT', $event->fresh()->delivery_outcome);
        self::assertNull($reminder->fresh()->published_at);
        self::assertNull($escalation->fresh()->published_at);
    }

    public function test_business_execution_projection_still_reads_published_authorization_event(): void
    {
        $request = Approval::factory()->authorized()->create(['workspace_id' => 'workspace-1']);
        $event = ApprovalOutboxMessage::factory()->forApproval($request)->create([
            'event_type' => 'REQUEST_AUTHORIZED',
            'payload' => ['request_id' => $request->request_id, 'sequence' => 2],
        ]);
        self::assertSame(1, $this->worker($this->publisher())->dispatch()['published']);
        self::assertNotNull($event->fresh()->published_at);
        self::assertSame(1, (new EloquentBusinessExecutionRepository)->project(20, $this->clock->now()));
        self::assertSame(1, DB::table('approval_business_executions')->count());
        self::assertSame('AUTHORIZED', $request->fresh()->status);
    }

    public function test_delivery_retries_with_backoff_then_succeeds(): void
    {
        $event = $this->event();
        $publisher = $this->publisher();
        $publisher->failuresRemaining = 1;
        $worker = $this->worker($publisher);
        self::assertSame(1, $worker->dispatch()['retried']);
        self::assertSame(0, $worker->dispatch()['published']);
        self::assertSame(1, $event->fresh()->attempts);
        self::assertNull($event->fresh()->published_at);
        $this->clock->current = $this->clock->now()->modify('+61 seconds');
        self::assertSame(1, $worker->dispatch()['published']);
        self::assertSame(2, $event->fresh()->attempts);
        self::assertCount(1, $publisher->received);
        self::assertSame(0, $worker->dispatch()['published']);
    }

    public function test_dead_letter_redrive_is_scoped_and_audited(): void
    {
        $event = $this->event();
        $publisher = $this->publisher();
        $publisher->failuresRemaining = 2;
        $worker = $this->worker($publisher, maxAttempts: 1);
        self::assertSame(1, $worker->dispatch()['dead']);
        self::assertNotNull($event->fresh()->failed_at);
        self::assertSame(1, $this->repository->stats($this->clock->now(), 'workspace-1')['dead']);
        self::assertFalse($this->repository->redrive('workspace-other', $event->uuid, 'ops-1', 'Retry', $this->clock->now()));
        self::assertTrue($this->repository->redrive('workspace-1', $event->uuid, 'ops-1', 'Transport recovered', $this->clock->now()));
        self::assertFalse($this->repository->redrive('workspace-1', $event->uuid, 'ops-1', 'Again', $this->clock->now()));
        self::assertDatabaseHas('approval_outbox_redrives', [
            'workspace_id' => 'workspace-1',
            'outbox_id' => $event->id,
            'previous_attempts' => 1,
            'operator_id' => 'ops-1',
        ]);
        self::assertSame(0, $event->fresh()->attempts);
        $publisher->failuresRemaining = 0;
        self::assertSame(1, $worker->dispatch()['published']);
        self::assertFalse($this->repository->redrive('workspace-1', $event->uuid, 'ops-1', 'Again', $this->clock->now()));
    }

    public function test_invalid_payload_fails_in_isolation_without_blocking_other_messages(): void
    {
        $bad = $this->event();
        $good = $this->event();
        // Use a valid JSON value that violates the outbox object contract. MySQL
        // rejects malformed JSON before the dispatcher can exercise its isolation.
        DB::table('approval_outbox')->where('id', $bad->id)->update(['payload' => '[1]']);
        $publisher = $this->publisher();
        $result = $this->worker($publisher, maxAttempts: 1)->dispatch();
        self::assertSame(1, $result['published']);
        self::assertSame(1, $result['dead']);
        self::assertNotNull($bad->fresh()->failed_at);
        self::assertNotNull($good->fresh()->published_at);
    }

    public function test_second_worker_cannot_claim_active_lease_and_stale_ack_is_rejected(): void
    {
        $event = $this->event();
        $first = $this->repository->claim($this->clock->now(), 10, 120);
        self::assertCount(1, $first);
        self::assertSame([], $this->repository->claim($this->clock->now(), 10, 120));
        $this->clock->current = $this->clock->now()->modify('+121 seconds');
        $second = $this->repository->claim($this->clock->now(), 10, 120);
        self::assertCount(1, $second);
        self::assertNotSame($first[0]->leaseToken, $second[0]->leaseToken);
        try {
            $this->repository->acknowledge($first[0], $this->clock->now());
            self::fail('Stale worker must not acknowledge a reassigned lease');
        } catch (DomainException $expected) {
            self::assertStringContainsString('lease lost', $expected->getMessage());
        }
        $this->repository->acknowledge($second[0], $this->clock->now());
        self::assertSame(2, $event->fresh()->attempts);
        self::assertNotNull($event->fresh()->published_at);
    }

    public function test_events_for_one_request_publish_in_order_and_dead_letter_blocks_successors(): void
    {
        $request = Approval::factory()->create(['workspace_id' => 'workspace-1']);
        $first = ApprovalOutboxMessage::factory()->forApproval($request)->create([
            'event_type' => 'REQUEST_SUBMITTED',
            'payload' => ['request_id' => $request->request_id, 'sequence' => 1],
        ]);
        $second = ApprovalOutboxMessage::factory()->forApproval($request)->create([
            'event_type' => 'STAGE_ACTIVATED',
            'payload' => ['request_id' => $request->request_id, 'sequence' => 2],
        ]);
        $publisher = $this->publisher();
        $publisher->failuresRemaining = 1;
        $worker = $this->worker($publisher, maxAttempts: 1);
        self::assertSame(1, $worker->dispatch()['dead']);
        self::assertSame(0, $worker->dispatch()['published']);
        self::assertNull($second->fresh()->published_at);
        self::assertSame(0, $second->fresh()->attempts);
        $publisher->failuresRemaining = 0;
        self::assertTrue($this->repository->redrive(
            'workspace-1', $first->uuid, 'ops', 'Transport repaired', $this->clock->now(),
        ));
        self::assertSame(1, $worker->dispatch()['published']);
        self::assertSame(1, $worker->dispatch()['published']);
        self::assertSame([$first->uuid, $second->uuid], array_map(
            static fn (ApprovalOutboxEvent $event): string => $event->uuid,
            $publisher->received,
        ));
    }

    public function test_workspace_scoped_stats_do_not_leak_other_workspaces(): void
    {
        $this->event('REQUEST_SUBMITTED', 'workspace-1');
        $this->event('REQUEST_SUBMITTED', 'workspace-2');
        self::assertSame(1, $this->repository->stats($this->clock->now(), 'workspace-1')['pending']);
        self::assertSame(1, $this->repository->stats($this->clock->now(), 'workspace-2')['pending']);
        self::assertSame(2, $this->repository->stats($this->clock->now())['pending']);
    }
}
