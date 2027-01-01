<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deleting a user deleted the services closed by this user, and was not possible for authors of news.
     */
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropForeign(['finalized_by']);
            $table->foreign('finalized_by')->references('id')->on('users')->onDelete('set null');
        });
        Schema::table('newss', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('newss', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users');
        });
        Schema::table('services', function (Blueprint $table) {
            $table->dropForeign(['finalized_by']);
            $table->foreign('finalized_by')->references('id')->on('users')->onDelete('cascade');
        });
    }
};
