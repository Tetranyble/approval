<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalManagedAssignmentFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalManagedAssignment extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_managed_assignments';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['actors' => 'array', 'revision' => 'integer', 'updated_at' => 'immutable_datetime'];

    protected static function newFactory(): ApprovalManagedAssignmentFactory
    {
        return ApprovalManagedAssignmentFactory::new()->connection(config('approval.persistence_connection'));
    }
}
