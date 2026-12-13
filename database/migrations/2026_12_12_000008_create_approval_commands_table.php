<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_commands', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->string('tenant_id', 80);
            $t->string('command_key', 160);
            $t->char('request_fingerprint', 64);
            $t->string('result_request_id', 100);
            $t->unique(['tenant_id', 'command_key'], 'approval_commands_key_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_commands');
    }
};
