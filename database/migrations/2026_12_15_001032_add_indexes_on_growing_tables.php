<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * #1032: indexes for reads of tables that only grow, each of which scanned its table without one.
     *
     * - `practice_capture_players(game_id, platform_id)`: the join to `trooper_game_identities` (and the dismissal
     *   lookups) on a player's game ID, which had only the `game_id` foreign key index. MySQL drops that index on its
     *   own once this one, which leads with `game_id`, can serve the foreign key.
     * - `audit_log(action, created_at)`: the Audit log's action list (`SELECT DISTINCT action`) and the newest entry
     *   of one action (the sync settings page's last org import).
     * - `notifications(read_at)`: the prune, which walks the notifications read before a cutoff in batches.
     * - `troopers(cav_position_id)`: the billet joins (`teamsOf`, `commandersOf`, `servingHoldingPositions`, `portfolioHolders`).
     */
    public function up(): void
    {
        Schema::table('practice_capture_players', fn (Blueprint $table) => $table->index(['game_id', 'platform_id']));
        Schema::table('audit_log', fn (Blueprint $table) => $table->index(['action', 'created_at']));
        Schema::table('notifications', fn (Blueprint $table) => $table->index('read_at'));
        Schema::table('troopers', fn (Blueprint $table) => $table->index('cav_position_id'));
    }

    public function down(): void
    {
        Schema::table('troopers', fn (Blueprint $table) => $table->dropIndex(['cav_position_id']));
        Schema::table('notifications', fn (Blueprint $table) => $table->dropIndex(['read_at']));
        Schema::table('audit_log', fn (Blueprint $table) => $table->dropIndex(['action', 'created_at']));
        Schema::table('practice_capture_players', function (Blueprint $table) {
            // MySQL will not drop the only index serving the `game_id` foreign key, so the one it dropped comes back first.
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->index('game_id', 'practice_capture_players_game_id_foreign');
            }
            $table->dropIndex(['game_id', 'platform_id']);
        });
    }
};
