<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a company or platoon flies or drives (19DEC26), ticked by its leadership on Unit settings: aviation, armor,
     * combined arms, any of them. A unit ticked here, or under a unit ticked here, keeps approved airframes or vehicles,
     * as does one that plays DCS. A unit without a row has none ticked. Portal-owned (AD-22), written only through
     * `AirframeRepository` by the audited `SetUnitArms` Command.
     */
    public function up(): void
    {
        Schema::create('unit_arms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained('units')->cascadeOnDelete();
            $table->boolean('aviation')->default(false);
            $table->boolean('armor')->default(false);
            $table->boolean('combined_arms')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_arms');
    }
};
