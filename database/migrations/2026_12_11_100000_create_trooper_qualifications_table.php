<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The skill badges each trooper holds on their milpac (`{{qualification}}` on the roll call): only the awards named
     * in `App\Models\QualificationBadge`, with the citation (which names the game it was earned in), the service records
     * dated the same day (which name it when the citation does not), the award date and the image Cav serves for it. Written only by the daily qualification sync, which replaces a trooper's rows with
     * what the milpac lists now.
     */
    public function up(): void
    {
        Schema::create('trooper_qualifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trooper_id')->constrained('troopers')->cascadeOnDelete();
            $table->string('award', 100);
            $table->text('details')->nullable();
            $table->text('same_day_records')->nullable();
            $table->date('awarded_on')->nullable();
            $table->string('image_url', 300)->nullable();
            $table->string('award_uid', 64)->nullable();
            $table->timestamps();
            $table->index('trooper_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trooper_qualifications');
    }
};
