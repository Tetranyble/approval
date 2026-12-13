<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalAuditFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalAudit extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_audits';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'immutable_datetime',
    ];

    protected static function newFactory(): ApprovalAuditFactory
    {
        return ApprovalAuditFactory::new()->connection(config('approval.persistence_connection'));
    }
}
