<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A leader's "Count this week" (13DEC26): a week the portal would excuse automatically (`Kpi\AutoExcused`, the first
     * week after joining or a transfer) that counts like any other week instead. One per trooper and Cav week; no row
     * means the automatic Excused stands. `section_id` is the roll call it was set on, for the audit log's unit filter.
     * `created_by` is who counted it. Set and taken off ("Excuse again") by an audited Command only.
     */
    public function up(): void
    {
        Schema::create('excused_week_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->dateTime('week_start');
            $table->foreignId('section_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['trooper_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('excused_week_overrides');
    }
};
