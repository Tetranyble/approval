<?php

namespace Tetranyble\Approval\Tests\Integration;

use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Application\Port\In\ApprovalSubject;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\HasApprovals;

class FluentChangeSubjectFixture extends Model implements ApprovalSubject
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
        return 'CHANGE_REQUEST';
    }
}
