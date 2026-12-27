<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_user', function (Blueprint $table) {
            //the recommended status an admin declined and the start of the season in which it was declined (#167)
            $table->string('dismissedStatus', 10)->nullable();
            $table->date('dismissedSeason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('client_user', function (Blueprint $table) {
            $table->dropColumn(['dismissedStatus', 'dismissedSeason']);
        });
    }
};
