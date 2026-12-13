<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tetranyble\Approval\Database\Factories\ApprovalFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class Approval extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approvals';

    protected $guarded = ['id'];

    protected $casts = [
        'routing_facts' => 'array',
        'domain_revision' => 'integer',
        'storage_version' => 'integer',
        'last_changed_at' => 'immutable_datetime',
    ];

    public function stages(): HasMany
    {
        return $this->hasMany(ApprovalStage::class, 'approval_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ApprovalVote::class, 'approval_id');
    }

    public function exceptionReviews(): HasMany
    {
        return $this->hasMany(ApprovalExceptionReviewTask::class, 'approval_id');
    }

    public function vetoReviews(): HasMany
    {
        return $this->hasMany(ApprovalVetoReview::class, 'approval_id');
    }

    public function timeoutActions(): HasMany
    {
        return $this->hasMany(ApprovalTimeoutAction::class, 'approval_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ApprovalAssignment::class, 'approval_id');
    }

    protected static function newFactory(): ApprovalFactory
    {
        return ApprovalFactory::new()->connection(config('approval.persistence_connection'));
    }
}
