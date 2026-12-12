<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The LOA forum a trooper should have posted in, set by the sync only when it differs from the one the thread is in
     * (`forum`), so a leader can have it reposted. Null when the thread is where it belongs, or the sync cannot tell.
     */
    public function up(): void
    {
        Schema::table('loas', function (Blueprint $table) {
            $table->string('expected_forum', 16)->nullable()->after('forum');
        });
    }

    public function down(): void
    {
        Schema::table('loas', function (Blueprint $table) {
            $table->dropColumn('expected_forum');
        });
    }
};
