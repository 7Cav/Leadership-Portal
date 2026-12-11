<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who may open the developer console (#834): a shell in portal-app from the portal. Granted and revoked only from
     * the host shell (`php artisan portal:console`), only ever held by an Admin, and like `is_admin` never
     * mass-assignable.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('has_console_access')->default(false)->after('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('has_console_access');
        });
    }
};
