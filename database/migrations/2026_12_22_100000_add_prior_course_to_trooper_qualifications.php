<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The aviation course a trooper passed in the days before a badge was awarded (22DEC26): wings are often given days
     * after the evaluation, on a day whose service records name no game, and this names it then. Filled by the next
     * daily qualification sync; null until then, and for a badge with no such course.
     */
    public function up(): void
    {
        Schema::table('trooper_qualifications', function (Blueprint $table) {
            $table->text('prior_course')->nullable()->after('same_day_records');
        });
    }

    public function down(): void
    {
        Schema::table('trooper_qualifications', function (Blueprint $table) {
            $table->dropColumn('prior_course');
        });
    }
};
