<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalBusinessExecutionFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalBusinessExecution extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_business_executions';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'attempts' => 'integer',
        'available_at' => 'immutable_datetime',
        'locked_until' => 'immutable_datetime',
        'succeeded_at' => 'immutable_datetime',
        'failed_at' => 'immutable_datetime',
    ];

    protected static function newFactory(): ApprovalBusinessExecutionFactory
    {
        return ApprovalBusinessExecutionFactory::new()->connection(config('approval.persistence_connection'));
    }
}
