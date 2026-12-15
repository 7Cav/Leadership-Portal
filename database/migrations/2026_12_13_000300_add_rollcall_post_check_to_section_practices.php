<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the reply reader last found about the roll call post itself (`RollcallPostCheck`): whether the linked
     * thread's opening post is there and a leader of the section, or of a unit above it, wrote it. `_detail` says who or
     * what, for a flagged result, and `_checked_at` when the thread was read. All null until the first read, and set
     * back to null when the thread link changes or the posted mark is undone.
     */
    public function up(): void
    {
        Schema::table('section_practices', function (Blueprint $table) {
            $table->string('rollcall_post_check', 20)->nullable()->after('rollcall_post_undo');
            $table->string('rollcall_post_check_detail')->nullable()->after('rollcall_post_check');
            $table->timestamp('rollcall_post_checked_at')->nullable()->after('rollcall_post_check_detail');
        });
    }

    public function down(): void
    {
        Schema::table('section_practices', function (Blueprint $table) {
            $table->dropColumn(['rollcall_post_check', 'rollcall_post_check_detail', 'rollcall_post_checked_at']);
        });
    }
};
