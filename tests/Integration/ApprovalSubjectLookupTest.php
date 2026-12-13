<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models\Approval;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Repositories\EloquentApprovalSubjectLookup;
use Tetranyble\Approval\Tests\TestCase;

class ApprovalSubjectLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_subject_and_workflow_scoping(): void
    {
        $a = Approval::factory()->create([
            'workspace_id' => 'workspace-a',
            'subject_type' => 'loan',
            'subject_id' => '42',
            'workflow_key' => 'LOAN',
        ]);
        Approval::factory()->create([
            'workspace_id' => 'workspace-b',
            'subject_type' => 'loan',
            'subject_id' => '42',
            'workflow_key' => 'LOAN',
        ]);
        Approval::factory()->create([
            'workspace_id' => 'workspace-a',
            'subject_type' => 'loan',
            'subject_id' => '42',
            'workflow_key' => 'PURCHASE',
        ]);

        $repo = new EloquentApprovalSubjectLookup;
        self::assertSame([$a->request_id], $repo->requestIds('workspace-a', 'loan', '42', 'LOAN', 10));
        self::assertSame([], $repo->requestIds('workspace-c', 'loan', '42', 'LOAN', 10));
    }
}
