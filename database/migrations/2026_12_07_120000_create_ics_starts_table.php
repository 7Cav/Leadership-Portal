<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who last started on a trooper's ICS, and when (07DEC26): a leader who copies the message or opens the forum PM
     * leaves a note, so another leader of the section sees "SGT Vasquez.R started it 2 minutes ago" and does not send a
     * second one. One per trooper and section; starting again moves it to the newest leader. It is the page's own
     * bookkeeping, not a personnel action, so it is not audited; marking sent stays the audited record.
     */
    public function up(): void
    {
        Schema::create('ics_starts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamps();
            $table->unique(['trooper_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ics_starts');
    }
};
