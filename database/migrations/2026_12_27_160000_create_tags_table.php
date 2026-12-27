<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('client_id')->unsigned();
            $table->string('name', 50);
            $table->string('color', 30);
            $table->smallInteger('sortorder')->unsigned()->default(0);
            $table->boolean('internal')->default(false);
            $table->timestamps();

            $table->unique(['client_id', 'name']);
            $table->foreign('client_id')->references('id')->on('clients')->onDelete('cascade');
        });

        Schema::create('taggables', function (Blueprint $table) {
            $table->integer('tag_id')->unsigned();
            $table->string('taggable_type', 30);
            $table->integer('taggable_id')->unsigned();

            $table->primary(['tag_id', 'taggable_type', 'taggable_id']);
            $table->index(['taggable_type', 'taggable_id']);
            $table->foreign('tag_id')->references('id')->on('tags')->onDelete('cascade');
        });

        //the filter each user has chosen, separate for each list (Tag::FILTER_...)
        Schema::create('user_filter_tags', function (Blueprint $table) {
            $table->integer('user_id')->unsigned();
            $table->string('list', 30);
            $table->integer('tag_id')->unsigned();

            $table->primary(['user_id', 'list', 'tag_id']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('tag_id')->references('id')->on('tags')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('user_filter_tags');
        Schema::dropIfExists('taggables');
        Schema::dropIfExists('tags');
    }
};
