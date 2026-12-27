<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateAlertGroupsTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('alert_groups', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('client_id')->unsigned();
            $table->foreign('client_id')->references('id')->on('clients')->onDelete('cascade');
            $table->string('name');
            $table->string('short_code', 20);
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        //Verweist auf client_user statt users: Verlässt jemand die Gliederung, entfällt auch die Zuordnung
        Schema::create('alert_group_client_user', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('alert_group_id')->unsigned();
            $table->foreign('alert_group_id')->references('id')->on('alert_groups')->onDelete('cascade');
            $table->integer('client_user_id')->unsigned();
            $table->foreign('client_user_id')->references('id')->on('client_user')->onDelete('cascade');
            $table->unique(['alert_group_id', 'client_user_id']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('alert_group_client_user');
        Schema::dropIfExists('alert_groups');
    }
}
