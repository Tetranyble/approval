<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tetranyble\Approval\Database\Factories\ApprovalOutboxMessageFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalOutboxMessage extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_outbox';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'array',
        'occurred_at' => 'immutable_datetime',
        'published_at' => 'immutable_datetime',
        'attempts' => 'integer',
    ];

    public function redrives(): HasMany
    {
        return $this->hasMany(ApprovalOutboxRedrive::class, 'outbox_id');
    }

    protected static function newFactory(): ApprovalOutboxMessageFactory
    {
        return ApprovalOutboxMessageFactory::new()->connection(config('approval.persistence_connection'));
    }
}
