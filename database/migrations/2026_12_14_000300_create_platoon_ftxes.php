<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Platoon FTXs (13DEC26): a platoon's own field training exercise, scheduled in the portal by its PL or PSG (or
     * anyone commanding above it) because it is posted in the platoon's forum, never on the 7Cav calendar. Company and
     * battalion FTXs are calendar operations and are read as such (#891).
     *
     * - `platoon_ftxes`: the platoon, the game it is played in, its title, start and end (UTC), the forum thread when
     *   there is one, and who scheduled it.
     * - `section_practices.replaced_by_ftx_id`: the FTX that stands in for that section's practice that Cav week, as the
     *   PL or PSG ticked it. The practice is then read over the FTX's window instead of its slot hour: the week is moved
     *   to the FTX's start (`slot_moved_to`) and runs until its end (`slot_moved_until`), so every reader of the week's
     *   window places it without reading the FTX.
     * - `event_captures.platoon_ftx_id`: a read of a platoon FTX's game servers, kept beside the calendar events' reads,
     *   so `calendar_event_id` may now be empty.
     * - `attendance.makeup_ftx_id`, `makeup_checks.ftx_id`: a make-up that stands for a platoon FTX.
     *
     * No foreign keys on `attendance` or `section_practices`: SQLite rebuilds the table to add one, and the rebuild drops
     * the enum CHECKs the schema tests hold them to. An FTX deleted since only loses its name on the roll call.
     */
    public function up(): void
    {
        Schema::create('platoon_ftxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('platoon_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('game_id')->nullable()->constrained('games')->nullOnDelete();
            $table->string('title', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('thread_url', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['platoon_id', 'starts_at']);
            $table->index('ends_at');
        });

        Schema::table('section_practices', function (Blueprint $table) {
            $table->unsignedBigInteger('replaced_by_ftx_id')->nullable()->after('slot_cancelled');
            // The end of a moved week's window, when it is not the hour after `slot_moved_to`: a replacing FTX's end.
            $table->dateTime('slot_moved_until')->nullable()->after('slot_moved_to');
            $table->index('replaced_by_ftx_id');
        });

        Schema::table('event_captures', function (Blueprint $table) {
            $table->unsignedBigInteger('calendar_event_id')->nullable()->change();
            $table->foreignId('platoon_ftx_id')->nullable()->after('calendar_event_id')->constrained('platoon_ftxes')->cascadeOnDelete();
            $table->unique(['platoon_ftx_id', 'game_id']);
        });

        Schema::table('attendance', function (Blueprint $table) {
            $table->unsignedBigInteger('makeup_ftx_id')->nullable()->after('makeup_event_id');
        });

        Schema::table('makeup_checks', function (Blueprint $table) {
            $table->foreignId('ftx_id')->nullable()->after('event_id')->constrained('platoon_ftxes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('makeup_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ftx_id');
        });

        Schema::table('attendance', function (Blueprint $table) {
            $table->dropColumn('makeup_ftx_id');
        });

        Schema::table('event_captures', function (Blueprint $table) {
            // MySQL backs the foreign key with the unique index, so the key comes off before the index.
            $table->dropForeign(['platoon_ftx_id']);
            $table->dropUnique(['platoon_ftx_id', 'game_id']);
            $table->dropColumn('platoon_ftx_id');
        });

        Schema::table('section_practices', function (Blueprint $table) {
            $table->dropIndex(['replaced_by_ftx_id']);
            $table->dropColumn(['replaced_by_ftx_id', 'slot_moved_until']);
        });

        Schema::dropIfExists('platoon_ftxes');
    }
};
