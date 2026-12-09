<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The moment an administrator set the temporary password (#269): the login refuses it after `auth.temporary_password_hours`.
 * NULL means no temporary password is waiting. Accounts that wait for a first change today start their window now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('temporary_password_set_at')->nullable()->after('must_change_password');
        });

        DB::table('users')->where('must_change_password', true)->update(['temporary_password_set_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('temporary_password_set_at');
        });
    }
};
