<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A press of the same answer again is no longer logged. Drop the repeats logged before that: a row whose person
     * gave the same answer on the same guide in their row just before it.
     */
    public function up(): void
    {
        $previous = [];
        $repeats = [];
        foreach (DB::table('guide_feedback')->orderBy('id')->cursor() as $row) {
            $key = $row->user_id.'|'.$row->guide;
            if (array_key_exists($key, $previous) && (bool) $previous[$key] === (bool) $row->helpful) {
                $repeats[] = $row->id;
            }
            $previous[$key] = $row->helpful;
        }

        foreach (array_chunk($repeats, 500) as $ids) {
            DB::table('guide_feedback')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        // The removed repeats said nothing the kept row does not.
    }
};
