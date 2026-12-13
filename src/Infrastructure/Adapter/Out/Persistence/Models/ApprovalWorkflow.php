<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalWorkflowFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalWorkflow extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_workflows';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'definition' => 'array',
        'published_at' => 'immutable_datetime',
    ];

    protected static function newFactory(): ApprovalWorkflowFactory
    {
        return ApprovalWorkflowFactory::new()->connection(config('approval.persistence_connection'));
    }
}
