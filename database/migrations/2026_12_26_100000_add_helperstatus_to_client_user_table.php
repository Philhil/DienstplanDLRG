<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class AddHelperstatusToClientUserTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('client_user', function (Blueprint $table) {
            $table->string('activityStatus', 10)->default('green');
            //null = noch nicht erfasst (bestehende Benutzer)
            $table->string('helperOriginType', 10)->nullable();
            $table->string('helperOriginName')->nullable();
            $table->string('helperOriginContact')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('client_user', function (Blueprint $table) {
            $table->dropColumn(['activityStatus', 'helperOriginType', 'helperOriginName', 'helperOriginContact']);
        });
    }
}
