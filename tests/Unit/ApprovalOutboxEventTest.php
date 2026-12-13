<?php

namespace Tetranyble\Approval\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tetranyble\Approval\Application\DTO\ApprovalOutboxEvent;
use Tetranyble\Approval\Application\Port\Out\Persistence\Records\GeneralOutboxLease;

class ApprovalOutboxEventTest extends TestCase
{
    private function lease(string $payload = '{}'): GeneralOutboxLease
    {
        return new GeneralOutboxLease(
            1, 'token', 1, '01HZY0ZGNGK0KJEVSTQY8G6W24',
            'workspace-1', 'request-1', 'REQUEST_AUTHORIZED', 'request-1:event:1',
            $payload, new DateTimeImmutable('2026-12-13T12:00:00Z'),
        );
    }

    public function test_empty_json_object_is_a_valid_payload(): void
    {
        $event = $this->lease()->toEvent();
        self::assertSame([], $event->payload);
        self::assertSame('workspace-1', $event->workspaceId);
    }

    public function test_malformed_json_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->lease('{')->toEvent();
    }

    public function test_array_payload_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->lease('[1,2,3]')->toEvent();
    }

    public function test_conflicting_workspace_in_payload_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->lease('{"workspace_id":"workspace-2"}')->toEvent();
    }

    public function test_timeout_notification_cannot_be_published_by_general_dispatcher(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ApprovalOutboxEvent(
            '01HZY0ZGNGK0KJEVSTQY8G6W24', 'workspace-1', 'request-1',
            'APPROVAL_TIMEOUT_REMIND', 'key', [], new DateTimeImmutable,
        );
    }

    public function test_invalid_public_ulid_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ApprovalOutboxEvent('123', 'workspace-1', 'request-1', 'REQUEST_AUTHORIZED', 'key', [], new DateTimeImmutable);
    }
}
