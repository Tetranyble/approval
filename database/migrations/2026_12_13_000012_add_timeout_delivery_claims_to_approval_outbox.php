<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_outbox', static function (Blueprint $t): void {
            $t->dateTime('available_at', 6)->nullable();
            $t->dateTime('locked_until', 6)->nullable();
            $t->string('lock_token', 64)->nullable();
            $t->dateTime('failed_at', 6)->nullable();
            $t->string('delivery_outcome', 16)->nullable(); // SENT | SKIPPED
            $t->index(['event_type', 'published_at', 'failed_at', 'available_at'], 'approval_timeout_delivery_idx');
        });
    }

    public function down(): void
    {
        Schema::table('approval_outbox', static function (Blueprint $t): void {
            $t->dropIndex('approval_timeout_delivery_idx');
            $t->dropColumn(['available_at', 'locked_until', 'lock_token', 'failed_at', 'delivery_outcome']);
        });
    }
};
