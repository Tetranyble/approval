<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Application\Port\In\ProvidesApprovalActors;
use Tetranyble\Approval\Application\Port\In\ProvidesApprovalSignatureData;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;

class FluentSubjectFixture extends Model implements ApprovalSubject, ProvidesApprovalActors, ProvidesApprovalSignatureData
{
    use HasApprovals;

    protected $table = 'fluent_subjects';

    protected $guarded = [];

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function approvalWorkflowKey(): string
    {
        return $this->workflow;
    }

    public function approvalSubjectType(): string
    {
        return 'REQUISITION';
    }

    public function approvalSelectedActors(): array
    {
        return ['UNIT_HEAD' => $this->unit_head_id];
    }

    public function approvalSignatureData(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency, 'unit_head_id' => $this->unit_head_id];
    }
}
