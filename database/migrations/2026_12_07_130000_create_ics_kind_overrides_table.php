<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A section leader's own pick of which ICS a trooper gets (07DEC26): new trooper, re-enlistment or incoming
     * transfer, for when the portal read how they arrived wrong. One per trooper and section; no row means the kind the
     * portal read. `from_unit` is where a transfer came from when the leader gives it. Set and cleared by an audited
     * Command.
     */
    public function up(): void
    {
        Schema::create('ics_kind_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('from_unit', 60)->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['trooper_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ics_kind_overrides');
    }
};
