<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The sync failure alert's memory: one row per sync S6 was told is failing, for as long as it keeps failing.
     * `failing_since` is when the first run of that streak started, so a streak that ended and a new one that began
     * between two checks are told apart. The row is deleted when S6 is told the sync works again.
     */
    public function up(): void
    {
        Schema::create('sync_alerts', function (Blueprint $table) {
            $table->string('source', 40)->primary();
            $table->dateTime('failing_since');
            $table->dateTime('alerted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_alerts');
    }
};
