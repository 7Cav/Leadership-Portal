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
        // Portal-owned (AD-22): a section's flights, the aviation take on fireteams (17DEC26). A trooper's seat is a
        // flight number and a place in it, written 1-1 to 1-4, then 2-1: `flight` 1 and up, `seat` 1 to 4, and seat 1
        // is the flight lead. A flight needs no lead to exist. One writer: the audited `SetFlightSeat` Command,
        // through `FireteamRepository`. Rows are read only for troopers still placed in the section, like fireteams.
        Schema::create('flight_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->unsignedTinyInteger('flight');
            $table->unsignedTinyInteger('seat');
            $table->timestamps();

            // One seat per trooper per section, and one trooper per seat.
            $table->unique(['section_id', 'trooper_id']);
            $table->unique(['section_id', 'flight', 'seat']);
        });

        // Whether a unit's sections group by flights instead of fireteams. On a section, its leaders' choice; on a
        // company, a policy over its sections. Null means "not set": a section then flies when its game is DCS.
        Schema::table('fireteam_settings', function (Blueprint $table) {
            $table->boolean('use_flights')->nullable()->after('sl_asl_lead_fireteams');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fireteam_settings', function (Blueprint $table) {
            $table->dropColumn('use_flights');
        });

        Schema::dropIfExists('flight_seats');
    }
};
