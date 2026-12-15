<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a make-up stands for (#661): the kind of attendance that made the week up, as the section's accountability
     * options name it (`sp`, `operation`, `class`, `ftx`, `event`, `server_hour`), and what backs it: the host section
     * of another section's practice, the calendar event, or the leader's note. A class also carries how the leader
     * confirmed it (`s7` or `graduation_post`, with the post's link). Set on a make-up marked by hand, and on an
     * automatic one from an operation (#891). Null on every other mark, and on a make-up marked before 0.10.0.
     *
     * `makeup_checks` keeps every hand-marked make-up as it was entered, never updated or deleted with the mark, so how
     * often a leader's make-up was not backed by the game servers can be counted later (Admins only).
     */
    public function up(): void
    {
        Schema::table('attendance', function (Blueprint $table) {
            $table->string('makeup_kind', 20)->nullable()->after('source');
            // No foreign keys on `attendance`: SQLite rebuilds the table to add one, and the rebuild drops the enum CHECKs
            // the schema tests hold it to. A unit or calendar event gone since only loses its name on the roll call.
            $table->unsignedBigInteger('makeup_section_id')->nullable()->after('makeup_kind');
            $table->unsignedBigInteger('makeup_event_id')->nullable()->after('makeup_section_id');
            $table->string('makeup_note', 500)->nullable()->after('makeup_event_id');
            $table->string('makeup_confirmed', 20)->nullable()->after('makeup_note');
            $table->string('makeup_link', 500)->nullable()->after('makeup_confirmed');
            $table->unsignedBigInteger('makeup_marked_by')->nullable()->after('makeup_link');
        });

        Schema::create('makeup_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            // The roll call it was marked on, and that week.
            $table->foreignId('section_id')->nullable()->constrained('units')->nullOnDelete();
            $table->dateTime('week_start');
            $table->string('kind', 20);
            $table->foreignId('host_section_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('calendar_events')->nullOnDelete();
            // The event's title as it was, so a calendar event deleted since still names itself.
            $table->string('label', 255)->nullable();
            // Who marked it: the signed-in user, and the trooper they are (their milpac, or the one they acted as).
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('marked_by_trooper_id')->nullable()->constrained('troopers')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['week_start']);
            $table->index(['marked_by_trooper_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('makeup_checks');

        Schema::table('attendance', function (Blueprint $table) {
            $table->dropColumn(['makeup_kind', 'makeup_section_id', 'makeup_event_id', 'makeup_note', 'makeup_confirmed', 'makeup_link', 'makeup_marked_by']);
        });
    }
};
