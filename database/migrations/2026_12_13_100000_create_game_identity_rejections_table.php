<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * #1002: a leader's Undo of an automatic link: the trooper, game and ID the automatic link must never pair again. A
     * leader can still link them by hand. Portal-owned (AD-22): not re-fetchable from any source, so it belongs on the
     * backup list. One writer, the audited Undo Command.
     */
    public function up(): void
    {
        Schema::create('game_identity_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->string('platform_id');
            $table->foreignId('rejected_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['trooper_id', 'game_id', 'platform_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_identity_rejections');
    }
};
