<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateWhatsappGroupsTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('whatsapp_groups', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('client_id')->unsigned();
            $table->foreign('client_id')->references('id')->on('clients')->onDelete('cascade');
            $table->string('name');
            //assigned = nur zugeordnete Personen, rule = alle Helfer, auf die die Regel passt
            $table->string('mode', 10)->default('assigned');
            $table->boolean('allow_yellow')->default(true);
            //eine Ausnahme je Zeile: Nummer;Notiz
            $table->text('exceptions')->nullable();
            $table->dateTime('last_checked_at')->nullable();
            $table->integer('last_checked_by')->unsigned()->nullable();
            $table->foreign('last_checked_by')->references('id')->on('users')->onDelete('set null');
            $table->timestamps();
        });

        //Verweist auf client_user statt users: Verlässt jemand die Gliederung, entfällt auch die Zuordnung
        Schema::create('whatsapp_group_client_user', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('whatsapp_group_id')->unsigned();
            $table->foreign('whatsapp_group_id')->references('id')->on('whatsapp_groups')->onDelete('cascade');
            $table->integer('client_user_id')->unsigned();
            $table->foreign('client_user_id')->references('id')->on('client_user')->onDelete('cascade');
            $table->unique(['whatsapp_group_id', 'client_user_id'], 'whatsapp_group_member_unique');
            $table->timestamps();
        });

        Schema::create('whatsapp_group_qualification', function (Blueprint $table) {
            $table->integer('whatsapp_group_id')->unsigned();
            $table->foreign('whatsapp_group_id')->references('id')->on('whatsapp_groups')->onDelete('cascade');
            $table->integer('qualification_id')->unsigned();
            $table->foreign('qualification_id')->references('id')->on('qualifications')->onDelete('cascade');
            $table->primary(['whatsapp_group_id', 'qualification_id'], 'whatsapp_group_qualification_primary');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('whatsapp_group_qualification');
        Schema::dropIfExists('whatsapp_group_client_user');
        Schema::dropIfExists('whatsapp_groups');
    }
}
