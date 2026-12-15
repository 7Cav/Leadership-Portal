<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server statistics: who was on each selected game server, public and training, one hour at a time. Portal-owned
     * (AD-22) and written only by `portal:collect-server-stats`; pruned after `portal.server_stats.retention_days`.
     *
     * `server_stat_reads` is one row per server and hour that was read (or failed to be): it says which hours the
     * stats cover, lets the next run catch up an hour that failed, and holds the hour's player count for the busiest
     * hours. `server_player_hours` is one row per player seen in such an hour. `platform_id` is stored lowercased, as
     * identities are matched; `minutes` is set only where the source knows how long (CRCON), never above 60. `day` is
     * the hour's UTC date, kept so the daily counts group the same way on MySQL and SQLite.
     */
    public function up(): void
    {
        Schema::create('server_stat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_server_id')->constrained('game_servers')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->dateTime('hour_start');
            $table->boolean('succeeded');
            $table->string('reason')->nullable();
            $table->unsignedSmallInteger('players')->default(0);
            $table->dateTime('read_at');

            $table->unique(['game_server_id', 'hour_start']);
            $table->index('hour_start');
        });

        Schema::create('server_player_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_server_id')->constrained('game_servers')->cascadeOnDelete();
            $table->foreignId('game_id')->constrained('games')->cascadeOnDelete();
            $table->dateTime('hour_start');
            $table->date('day');
            $table->string('platform_id', 64);
            $table->string('id_source', 16)->nullable();
            $table->string('player_name', 191);
            $table->unsignedTinyInteger('minutes')->nullable();

            $table->unique(['game_server_id', 'hour_start', 'platform_id'], 'server_player_hours_unique');
            $table->index(['hour_start']);
            $table->index(['day']);
            $table->index(['game_id', 'platform_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_player_hours');
        Schema::dropIfExists('server_stat_reads');
    }
};
