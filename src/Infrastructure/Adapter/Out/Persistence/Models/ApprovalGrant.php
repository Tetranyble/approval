<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalGrantFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalGrant extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_grants';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'valid_from' => 'immutable_datetime',
        'valid_until' => 'immutable_datetime',
        'revoked_at' => 'immutable_datetime',
    ];

    protected static function newFactory(): ApprovalGrantFactory
    {
        return ApprovalGrantFactory::new()->connection(config('approval.persistence_connection'));
    }
}
