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
        // The trooper's Discord user id as Cav's roster reports it (`discordId`, #1228), only to link to their Discord
        // profile. A synced value, overwritten whenever the roster sync reads the trooper and cleared when Cav sends none;
        // a string because a snowflake is up to 20 digits. Personal data: the departed-data purge clears it with the other
        // identity columns.
        Schema::table('troopers', function (Blueprint $table) {
            $table->string('discord_id', 20)->nullable()->after('forum_user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('troopers', function (Blueprint $table) {
            $table->dropColumn('discord_id');
        });
    }
};
