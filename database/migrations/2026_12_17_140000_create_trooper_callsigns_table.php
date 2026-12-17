<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aviator callsigns (17DEC26): one row per trooper per AO, the AO being the game their primary unit plays. A trooper
     * with wings in more than one AO keeps a callsign in each, and a transfer or a company growing into a battalion
     * leaves them as they are. `story` is where the callsign comes from, read only by the AO's HQ; `story_unknown` is
     * the "Unknown" tick for a callsign whose story nobody knows. A callsign asks for wings earned in the AO's game;
     * `wings_override` is the AO HQ giving one to a trooper without them. A null callsign is one set and then cleared.
     * Portal-owned (AD-22), written only through `CallsignRepository` by the audited `SetTrooperCallsign` Command.
     */
    public function up(): void
    {
        Schema::create('trooper_callsigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->string('callsign', 40)->nullable();
            $table->text('story')->nullable();
            $table->boolean('story_unknown')->default(false);
            $table->boolean('wings_override')->default(false);
            $table->timestamps();
            $table->unique(['trooper_id', 'game_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trooper_callsigns');
    }
};
