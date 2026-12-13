<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalWorkflowAdminEventFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalWorkflowAdminEvent extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_workflow_admin_events';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['details' => 'array'];

    protected static function newFactory(): ApprovalWorkflowAdminEventFactory
    {
        return ApprovalWorkflowAdminEventFactory::new()->connection(config('approval.persistence_connection'));
    }
}
