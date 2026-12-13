<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalAssignmentSlot extends Model
{
    use Uuidable;

    protected $table = 'approval_assignment_slots';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['weight' => 'integer', 'ordinal' => 'integer'];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }
}
