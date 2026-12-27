<?php

use App\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Numbers that are not clear stay as they are, the admins see them in the list of users (#176). */
    public function up(): void
    {
        DB::table('users')->whereNotNull('mobilenumber')->select('id', 'mobilenumber')->chunkById(200, function ($users) {
            foreach ($users as $user) {
                $number = trim($user->mobilenumber) === '' ? null : PhoneNumber::normalize($user->mobilenumber, true) ?? $user->mobilenumber;
                if ($number !== $user->mobilenumber) {
                    DB::table('users')->where('id', $user->id)->update(['mobilenumber' => $number]);
                }
            }
        });
    }

    /** The old spelling is not kept, the numbers are the same. */
    public function down(): void
    {
    }
};
