<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tetranyble\Approval\Database\Factories\ApprovalAssignmentFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Support\PublicColumns;

class ApprovalAssignment extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_assignments';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'slots' => 'array',
        'position_actors' => 'array',
        'business_ordered' => 'boolean',
        'resolved_at' => 'immutable_datetime',
    ];

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    protected static function booted(): void
    {
        // Factory/model inserts update the same read index as the repository.
        // Repository Query Builder inserts do not fire Eloquent model events.
        static::created(static function (self $assignment): void {
            $rows = [];
            foreach ($assignment->slots ?? [] as $index => $slot) {
                if (! is_array($slot) || ! is_string($slot['principal_id'] ?? null) ||
                    trim($slot['principal_id']) === '' ||
                    (int) ($slot['weight'] ?? 0) < 1 ||
                    (int) ($slot['ordinal'] ?? -1) !== $index) {
                    throw new \DomainException('Invalid frozen assignment slot');
                }
                $rows[] = [
                    'approval_id' => $assignment->approval_id,
                    ...PublicColumns::forWorkspace((string) $assignment->workspace_id),
                    'stage_key' => $assignment->stage_key,
                    'principal_id' => $slot['principal_id'],
                    'weight' => (int) $slot['weight'],
                    'ordinal' => $index,
                ];
            }
            if ($rows === []) {
                throw new \DomainException('Frozen assignment must have voters');
            }
            $assignment->getConnection()->table('approval_assignment_slots')->insert($rows);
        });
    }

    protected static function newFactory(): ApprovalAssignmentFactory
    {
        return ApprovalAssignmentFactory::new()->connection(config('approval.persistence_connection'));
    }
}
