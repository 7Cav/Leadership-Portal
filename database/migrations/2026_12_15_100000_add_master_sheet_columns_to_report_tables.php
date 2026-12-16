<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Master report sheet (#185) remembers what it was last sent: `master_sheet_digest` is a SHA-256 over the record
     * posted to S6 HQ's endpoint, so a retry or a send again with nothing changed posts nothing, and an edit posts the
     * new version. A section report also keeps when it went (`master_sheet_sent_at`); a staff report already has
     * `sheet_pushed_at` for that, which the page reads.
     */
    public function up(): void
    {
        Schema::table('staff_reports', function (Blueprint $table) {
            $table->string('master_sheet_digest', 64)->nullable()->after('sheet_range');
        });

        Schema::table('weekly_reports', function (Blueprint $table) {
            $table->dateTime('master_sheet_sent_at')->nullable()->after('sent_from');
            $table->string('master_sheet_digest', 64)->nullable()->after('master_sheet_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('staff_reports', function (Blueprint $table) {
            $table->dropColumn('master_sheet_digest');
        });

        Schema::table('weekly_reports', function (Blueprint $table) {
            $table->dropColumn(['master_sheet_sent_at', 'master_sheet_digest']);
        });
    }
};
