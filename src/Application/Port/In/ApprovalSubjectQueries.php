<?php

namespace Tetranyble\Approval\Application\Port\In;

interface ApprovalSubjectQueries
{
    /** Public-safe summary of the most recent request, or null. */
    public function latest(ApprovalSubject $subject, string $actorId): ?array;

    /** @return list<array<string, string|null>> */
    public function history(ApprovalSubject $subject, string $actorId, int $limit = 20): array;

    /** True only when the latest request is in progress. */
    public function hasPending(ApprovalSubject $subject, string $actorId): bool;

    /** True only when the latest request is authorized. */
    public function isAuthorized(ApprovalSubject $subject, string $actorId): bool;
}
