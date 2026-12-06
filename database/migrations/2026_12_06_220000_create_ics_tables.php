<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ICS a section sends a trooper who has just joined it (B/2-7 feedback, 29OCT26). Portal-owned (AD-22): written
     * only by `IcsRepository` for the audited ICS Commands.
     *
     * `ics_templates` holds the message a unit's leaders wrote, one per unit. A section uses its own, else the nearest
     * unit above it with one, else the portal's starting text. `ics_records` says a trooper was sent the ICS of the
     * section they are in: one row per trooper and section, so a trooper who moves to another section needs that
     * section's ICS. The portal never sends the message itself: the leader sends it on the forum and marks it here.
     */
    public function up(): void
    {
        Schema::create('ics_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained('units')->cascadeOnDelete();
            $table->text('body');
            // Who saved it last: the person, or the Admin while acting as someone.
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ics_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->timestamp('sent_at');
            // Who marked it sent: the person, or the Admin while acting as someone.
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['trooper_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ics_records');
        Schema::dropIfExists('ics_templates');
    }
};
