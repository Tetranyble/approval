<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalTimeoutActionFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalTimeoutAction extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_timeout_actions';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'due_at' => 'immutable_datetime',
        'processed_at' => 'immutable_datetime',
    ];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    protected static function newFactory(): ApprovalTimeoutActionFactory
    {
        return ApprovalTimeoutActionFactory::new()->connection(config('approval.persistence_connection'));
    }
}
