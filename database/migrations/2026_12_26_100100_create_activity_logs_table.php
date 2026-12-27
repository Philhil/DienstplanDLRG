<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateActivityLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->increments('id');

            //no foreign keys: entries stay, with their ids, when a user or client is deleted
            $table->integer('client_id')->unsigned()->nullable();
            $table->integer('actor_id')->unsigned()->nullable();

            $table->string('action', 50);
            $table->string('subject_type', 30)->nullable();
            $table->integer('subject_id')->unsigned()->nullable();
            $table->string('subject_label', 400)->nullable();

            $table->json('changes')->nullable();
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['client_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('activity_logs');
    }
}
