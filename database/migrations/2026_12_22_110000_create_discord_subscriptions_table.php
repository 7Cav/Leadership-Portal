<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Epic 9 (9.3, 9.4): who asked for Discord messages from CavBot, and of what. One row per forum account and topic
     * (`reminders`, `notifications`); no row means off. Keyed by the forum account rather than the portal account, so a
     * trooper who cannot sign in to the portal can later be opted in from CavBot itself; `via` says where it was turned
     * on (`portal`, or `cavbot` once CavBot offers it).
     */
    public function up(): void
    {
        Schema::create('discord_subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('forum_user_id');
            $table->string('topic', 20);
            $table->string('via', 20);
            $table->timestamp('created_at')->nullable();

            $table->primary(['forum_user_id', 'topic']);
            $table->index(['topic', 'forum_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_subscriptions');
    }
};
