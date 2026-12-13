<?php

namespace Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tetranyble\Approval\Database\Factories\ApprovalCommandReceiptFactory;
use Tetranyble\Approval\Infrastructure\Adapter\Out\Persistence\Concerns\Uuidable;

class ApprovalCommandReceipt extends Model
{
    use HasFactory;
    use Uuidable;

    protected $table = 'approval_commands';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected static function newFactory(): ApprovalCommandReceiptFactory
    {
        return ApprovalCommandReceiptFactory::new()->connection(config('approval.persistence_connection'));
    }
}
