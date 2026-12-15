<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * IMO.Bot sends the ICS (Epic 11). Portal-owned (AD-22), written only by `IcsRepository` for the audited ICS Commands.
     *
     * `ics_records` says how a trooper was sent it: `sent_via` `manual` (a leader sent the PM and marked it, as before) or
     * `bot`, with the forum conversation IMO.Bot started in `conversation_id`.
     *
     * `ics_bot_sends` is one IMO.Bot send per trooper and section: queued, sending, sent or failed, with the text that went
     * (a leader may edit it before sending), the forum user ids put on the conversation, and the reason when it failed. A
     * failed one may be sent again; a sent one never is. `acting` keeps who was really acting when it was queued (an Admin
     * acting as a leader), so the job's audit entry names them.
     *
     * `ics_auto_adds` holds the leaders of a platoon or company who asked to be added to every new ICS conversation below it.
     */
    public function up(): void
    {
        Schema::table('ics_records', function (Blueprint $table) {
            $table->string('sent_via', 10)->default('manual')->after('sent_by');
            $table->unsignedBigInteger('conversation_id')->nullable()->after('sent_via');
        });

        Schema::create('ics_bot_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10);
            $table->string('title', 100);
            $table->text('message');
            $table->json('recipient_ids');
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('error', 255)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('acting')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['trooper_id', 'unit_id']);
        });

        Schema::create('ics_auto_adds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ics_auto_adds');
        Schema::dropIfExists('ics_bot_sends');

        Schema::table('ics_records', function (Blueprint $table) {
            $table->dropColumn(['sent_via', 'conversation_id']);
        });
    }
};
