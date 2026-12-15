<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many reads of a source failed in a row, since when, and when S6 was told: the feed failure alert. A read that
     * answers sets the count back to 0 and clears the other two. `alerted_at` is set once a streak reaches the alert's
     * threshold, so one streak tells S6 once.
     */
    public function up(): void
    {
        Schema::table('telemetry_connections', function (Blueprint $table) {
            $table->unsignedInteger('consecutive_failures')->default(0)->after('last_failure_reason');
            $table->dateTime('failing_since')->nullable()->after('consecutive_failures');
            $table->dateTime('alerted_at')->nullable()->after('failing_since');
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_connections', function (Blueprint $table) {
            $table->dropColumn(['consecutive_failures', 'failing_since', 'alerted_at']);
        });
    }
};
