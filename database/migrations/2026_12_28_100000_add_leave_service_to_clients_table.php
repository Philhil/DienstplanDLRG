<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            //may users remove themselves from a service, and until how many days before it (#63)
            $table->boolean('leaveServiceAllowed')->default(false);
            $table->unsignedSmallInteger('leaveServiceDays')->default(14);
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['leaveServiceAllowed', 'leaveServiceDays']);
        });
    }
};
