<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A news item can be addressed to several qualifications. Without a row it is addressed to everybody.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('news_qualification', function (Blueprint $table) {
            $table->integer('news_id')->unsigned();
            $table->integer('qualification_id')->unsigned();
            $table->primary(['news_id', 'qualification_id']);
            $table->foreign('news_id')->references('id')->on('newss')->onDelete('cascade');
            $table->foreign('qualification_id')->references('id')->on('qualifications')->onDelete('cascade');
        });

        DB::table('news_qualification')->insertUsing(['news_id', 'qualification_id'],
            DB::table('newss')->whereNotNull('qualification_id')->select('id', 'qualification_id'));

        Schema::table('newss', function (Blueprint $table) {
            $table->dropForeign(['qualification_id']);
            $table->dropColumn('qualification_id');
        });
    }

    /**
     * Reverse the migrations. Only one qualification per news item can be kept.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('newss', function (Blueprint $table) {
            $table->integer('qualification_id')->unsigned()->nullable();
            $table->foreign('qualification_id')->references('id')->on('qualifications')->onDelete('set null');
        });

        DB::table('newss')->update(['qualification_id' => DB::table('news_qualification')
            ->selectRaw('min(qualification_id)')->whereColumn('news_id', 'newss.id')]);

        Schema::dropIfExists('news_qualification');
    }
};
