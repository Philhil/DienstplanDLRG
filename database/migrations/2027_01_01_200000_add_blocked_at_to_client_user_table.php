<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_user', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable();
        });
    }

    public function down(): void
    {
        //blocked members are not approved, without the column they look like applicants:
        //still no access, but every admin could approve them
        Schema::table('client_user', function (Blueprint $table) {
            $table->dropColumn('blocked_at');
        });
    }
};
