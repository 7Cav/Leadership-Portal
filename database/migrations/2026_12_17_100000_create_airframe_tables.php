<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Airframes and vehicles (17DEC26). `airframe_lists` is a unit's approved list, kept by its leadership (a platoon
     * or any unit above one): whether it names airframes or vehicles, and the names in the order they were given. A
     * unit without a row uses the nearest list above it. `trooper_airframes` is the one a trooper's section leaders
     * picked for them from that list (`{{airframe}}` on the roll call); a null name is one picked and then cleared.
     * Portal-owned (AD-22), written only through `AirframeRepository` by the audited airframe Commands.
     */
    public function up(): void
    {
        Schema::create('airframe_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained('units')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->json('items');
            $table->timestamps();
        });

        Schema::create('trooper_airframes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->unique()->constrained('troopers')->cascadeOnDelete();
            $table->string('name', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trooper_airframes');
        Schema::dropIfExists('airframe_lists');
    }
};
