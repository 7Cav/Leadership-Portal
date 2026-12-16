<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Operations, FTXs and S7 classes read from the game servers as make-up data (#891).
     *
     * `event_captures` is one read of a calendar event's game servers for one game that claims it, over the event's own
     * length on the calendar (`calendar_events.starts_at` to `ends_at`): `captured` when every server answered, else
     * `failed` with the reason, retried by the next run. `event_sightings` is who the servers saw there, by their linked
     * game identity, with their minutes (null when the server keeps no time).
     */
    public function up(): void
    {
        Schema::create('event_captures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calendar_event_id')->constrained('calendar_events')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('status', 20);
            $table->string('error', 500)->nullable();
            $table->dateTime('window_start');
            $table->dateTime('window_end');
            $table->dateTime('captured_at')->nullable();
            $table->foreignId('sync_run_id')->nullable()->constrained('sync_runs')->nullOnDelete();
            $table->timestamps();

            $table->unique(['calendar_event_id', 'game_id']);
            $table->index(['status', 'window_end']);
        });

        Schema::create('event_sightings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_capture_id')->constrained('event_captures')->cascadeOnDelete();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->unsignedInteger('minutes')->nullable();

            $table->unique(['event_capture_id', 'trooper_id']);
            $table->index('trooper_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_sightings');
        Schema::dropIfExists('event_captures');
    }
};
