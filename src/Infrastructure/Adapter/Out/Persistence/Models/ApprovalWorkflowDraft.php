<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalWorkflowDraftFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalWorkflowDraft extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_workflow_drafts';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['definition' => 'array', 'draft_revision' => 'integer'];

    protected static function newFactory(): ApprovalWorkflowDraftFactory
    {
        return ApprovalWorkflowDraftFactory::new()->connection(config('approval.persistence_connection'));
    }
}
