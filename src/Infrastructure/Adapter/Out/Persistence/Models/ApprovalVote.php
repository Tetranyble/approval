<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalVoteFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalVote extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_votes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'decided_at' => 'immutable_datetime',
        'original_decided_at' => 'immutable_datetime',
        'automatic' => 'boolean',
    ];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    protected static function newFactory(): ApprovalVoteFactory
    {
        return ApprovalVoteFactory::new()->connection(config('approval.persistence_connection'));
    }
}
