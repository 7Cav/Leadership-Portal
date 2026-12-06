<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A unit's patch (#757): the image `{{patch}}` prints and the public `/patches/{unit}.png` serves. Portal-owned
     * (AD-22): written only by `UnitPatchRepository` for the audited patch Commands. The image itself is on the private
     * `unit-patches` disk under a name the portal made up (`path`); what is stored there is never the uploaded file but
     * the portal's own PNG re-encoding of it, 100 pixels high. `sha256` is that PNG's hash, the image's ETag.
     */
    public function up(): void
    {
        Schema::create('unit_patches', function (Blueprint $table) {
            $table->id();
            // One patch per unit; it goes with the unit.
            $table->foreignId('unit_id')->unique()->constrained('units')->cascadeOnDelete();
            $table->string('path', 64);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->char('sha256', 64);
            // `upload` (saved on the roster's Admin tab) or `wiki` (the one-time import from the wiki's order of battle).
            $table->string('source', 16);
            // For a wiki import, the image address it came from.
            $table->string('source_url', 500)->nullable();
            // Who saved it last: the person, or the Admin while acting as someone.
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_patches');
    }
};
