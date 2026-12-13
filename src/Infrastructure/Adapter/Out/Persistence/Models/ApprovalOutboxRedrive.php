<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalOutboxRedriveFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalOutboxRedrive extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_outbox_redrives';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['created_at' => 'immutable_datetime', 'previous_attempts' => 'integer'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(ApprovalOutboxMessage::class, 'outbox_id');
    }

    protected static function newFactory(): ApprovalOutboxRedriveFactory
    {
        return ApprovalOutboxRedriveFactory::new()->connection(config('approval.persistence_connection'));
    }
}
