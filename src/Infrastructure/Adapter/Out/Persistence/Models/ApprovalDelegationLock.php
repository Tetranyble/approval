<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalDelegationLockFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalDelegationLock extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_delegation_locks';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function newFactory(): ApprovalDelegationLockFactory
    {
        return ApprovalDelegationLockFactory::new()->connection(config('approval.persistence_connection'));
    }
}
