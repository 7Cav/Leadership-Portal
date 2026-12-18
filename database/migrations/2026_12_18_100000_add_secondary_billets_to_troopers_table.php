<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The titles of a trooper's secondary billets (`secondaries[].positionTitle` on Cav's roster), a JSON list of
     * strings, synced and overwritten on every run like `billet`. Null until the first sync after this migration, and
     * for a row Cav listed but could not be read. A secondary billet that is a leadership billet by its title lets its
     * holder sign in (`Authorization\PortalRole`); placement and command still follow the primary billet alone.
     */
    public function up(): void
    {
        Schema::table('troopers', function (Blueprint $table) {
            $table->json('secondary_billets')->nullable()->after('billet');
        });
    }

    public function down(): void
    {
        Schema::table('troopers', function (Blueprint $table) {
            $table->dropColumn('secondary_billets');
        });
    }
};
