<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalVetoReviewFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalVetoReview extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_veto_reviews';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['reviewed_at' => 'immutable_datetime'];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    protected static function newFactory(): ApprovalVetoReviewFactory
    {
        return ApprovalVetoReviewFactory::new()->connection(config('approval.persistence_connection'));
    }
}
