<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalWorkflowHeadFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalWorkflowHead extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_workflow_heads';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function newFactory(): ApprovalWorkflowHeadFactory
    {
        return ApprovalWorkflowHeadFactory::new()->connection(config('approval.persistence_connection'));
    }
}
