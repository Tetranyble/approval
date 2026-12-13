<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalGrantEventFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalGrantEvent extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_grant_events';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['occurred_at' => 'immutable_datetime'];

    protected static function newFactory(): ApprovalGrantEventFactory
    {
        return ApprovalGrantEventFactory::new()->connection(config('approval.persistence_connection'));
    }
}
