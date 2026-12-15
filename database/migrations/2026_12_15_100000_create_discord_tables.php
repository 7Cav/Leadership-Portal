<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Epic 9, the portal and cavbot2. `discord_messages` is the log of every Discord direct message the portal asked
     * cavbot2 to send one person: why (`reason`), to whom (their forum account, and the trooper or portal account when
     * known), who asked (`sender_id`, null when the portal sent it on its own), what it was about (`subject`, so a
     * reminder goes once) and whether cavbot2 reached them (`outcome`: `sent`, or `unlinked` when no Discord account is
     * linked to the forum one). `discord_links` caches, per forum account, whether cavbot2 knows a Discord account for it,
     * so a leader sees who cannot be reached before sending.
     */
    public function up(): void
    {
        Schema::create('discord_messages', function (Blueprint $table) {
            $table->id();
            $table->string('reason', 40);
            $table->unsignedBigInteger('forum_user_id')->nullable();
            $table->string('username')->nullable();
            $table->foreignId('trooper_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 100)->nullable();
            $table->string('outcome', 20);
            $table->timestamp('created_at')->nullable();

            $table->index(['trooper_id', 'reason', 'created_at']);
            $table->index(['forum_user_id', 'reason', 'subject']);
        });

        Schema::create('discord_links', function (Blueprint $table) {
            $table->unsignedBigInteger('forum_user_id')->primary();
            $table->boolean('linked');
            $table->timestamp('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_links');
        Schema::dropIfExists('discord_messages');
    }
};
