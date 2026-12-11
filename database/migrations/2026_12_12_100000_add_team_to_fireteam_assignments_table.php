<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The letter a fireteam goes by, kept on its leader's row: 0 is the first letter of the company's alphabet
        // (Alpha, or Able for a WW2 company), 1 the second, and so on. A new fireteam takes the first free letter and
        // keeps it, so adding a fireteam or a change of rank never renames the others. Null on member rows, and on
        // leader rows written before this column, which take the free letters in post order until their section's
        // fireteams next change (`App\Rollcall\SectionFireteams`).
        Schema::table('fireteam_assignments', function (Blueprint $table) {
            $table->unsignedTinyInteger('team')->nullable()->after('leader_trooper_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fireteam_assignments', function (Blueprint $table) {
            $table->dropColumn('team');
        });
    }
};
