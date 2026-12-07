<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a departed trooper last came back to a serving roster (06DEC26), for the ICS page to tell a re-enlistment
     * from a new trooper or a transfer. Written by the roster sync as the status returns to a serving one, the moment it
     * clears `departed_at`. Cav's roster says nothing of earlier returns, so a trooper who came back before this column
     * existed has none.
     */
    public function up(): void
    {
        Schema::table('troopers', function (Blueprint $table) {
            $table->timestamp('returned_at')->nullable()->after('departed_at');
        });
    }

    public function down(): void
    {
        Schema::table('troopers', function (Blueprint $table) {
            $table->dropColumn('returned_at');
        });
    }
};
