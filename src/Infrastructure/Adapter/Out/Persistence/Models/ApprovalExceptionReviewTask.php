<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalExceptionReviewTaskFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalExceptionReviewTask extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_exception_reviews';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['rule_version' => 'integer', 'requested_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];

    protected static function newFactory(): ApprovalExceptionReviewTaskFactory
    {
        return ApprovalExceptionReviewTaskFactory::new()->connection(config('approval.persistence_connection'));
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }
}
