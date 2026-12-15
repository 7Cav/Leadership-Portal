<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a source already knows about who an unmatched player may be (#155): DCS Dragnet ties some pilots to a
        // forum name or a milpac id. Only a hint for the leader, never a link on its own.
        Schema::table('practice_capture_players', function (Blueprint $table) {
            $table->string('hint_forum_name', 100)->nullable()->after('minutes');
            $table->unsignedBigInteger('hint_milpac_id')->nullable()->after('hint_forum_name');
        });
    }

    public function down(): void
    {
        Schema::table('practice_capture_players', function (Blueprint $table) {
            $table->dropColumn(['hint_forum_name', 'hint_milpac_id']);
        });
    }
};
