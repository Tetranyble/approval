<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalStageFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalStage extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_stages';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'activated_at' => 'immutable_datetime',
        'expiry_at' => 'immutable_datetime',
    ];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    protected static function newFactory(): ApprovalStageFactory
    {
        return ApprovalStageFactory::new()->connection(config('approval.persistence_connection'));
    }
}
