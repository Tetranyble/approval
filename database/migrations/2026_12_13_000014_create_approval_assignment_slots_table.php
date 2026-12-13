<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection(config('approval.persistence_connection'));
        // Fail before DDL if old JSON data cannot produce a valid immutable slot index.
        // This is especially important on MySQL, where DDL may auto-commit.
        $db->table('approval_assignments')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $this->slots($row);
            }
        });

        // Supports retry after MySQL DDL succeeded but a previous backfill was interrupted.
        if (! Schema::hasTable('approval_assignment_slots')) {
            Schema::create('approval_assignment_slots', function (Blueprint $t): void {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('approval_id');
                $t->string('stage_key', 80);
                $t->string('principal_id', 100);
                $t->unsignedInteger('weight');
                $t->unsignedInteger('ordinal');
                $t->unique(['approval_id', 'stage_key', 'principal_id'], 'approval_slot_principal_uq');
                $t->unique(['approval_id', 'stage_key', 'ordinal'], 'approval_slot_ordinal_uq');
                $t->index(['principal_id', 'id'], 'approval_slot_inbox_ix');
                $t->foreign(['approval_id', 'stage_key'], 'approval_slot_assignment_fk')
                    ->references(['approval_id', 'stage_key'])
                    ->on('approval_assignments')->restrictOnDelete();
            });
        }

        $db->table('approval_assignments')->orderBy('id')->chunkById(200, function ($rows) use ($db): void {
            foreach ($rows as $row) {
                $batch = $this->slots($row);
                $indexed = $db->table('approval_assignment_slots')
                    ->where('approval_id', $row->approval_id)
                    ->where('stage_key', $row->stage_key)
                    ->orderBy('ordinal')->get(['principal_id', 'weight', 'ordinal']);
                if ($indexed->isNotEmpty()) {
                    if ($indexed->count() !== count($batch)) {
                        throw new RuntimeException('Incomplete indexed assignment; correct before retrying migration');
                    }
                    foreach ($indexed as $i => $stored) {
                        if ($stored->principal_id !== $batch[$i]['principal_id'] ||
                            (int) $stored->weight !== $batch[$i]['weight'] ||
                            (int) $stored->ordinal !== $batch[$i]['ordinal']) {
                            throw new RuntimeException('Conflicting indexed assignment; migration aborted');
                        }
                    }

                    continue;
                }
                $db->table('approval_assignment_slots')->insert($batch);
            }
        });
    }

    /** @return non-empty-list<array{approval_id:int,stage_key:string,principal_id:string,weight:int,ordinal:int}> */
    private function slots(object $row): array
    {
        $slots = json_decode((string) $row->slots, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($slots) || $slots === [] || ! array_is_list($slots)) {
            throw new RuntimeException('Invalid stored approval assignment; migration aborted');
        }
        $batch = [];
        $seen = [];
        foreach ($slots as $offset => $slot) {
            if (! is_array($slot) || ! is_string($slot['principal_id'] ?? null) ||
                trim($slot['principal_id']) === '' ||
                ! is_numeric($slot['weight'] ?? null) || (int) $slot['weight'] < 1 ||
                ! array_key_exists('ordinal', $slot) || (int) $slot['ordinal'] !== $offset ||
                isset($seen[$slot['principal_id']])) {
                throw new RuntimeException('Invalid or duplicate frozen slot; migration aborted');
            }
            $seen[$slot['principal_id']] = true;
            $batch[] = [
                'approval_id' => (int) $row->approval_id,
                'stage_key' => (string) $row->stage_key,
                'principal_id' => $slot['principal_id'],
                'weight' => (int) $slot['weight'],
                'ordinal' => $offset,
            ];
        }

        return $batch;
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_assignment_slots');
    }
};
