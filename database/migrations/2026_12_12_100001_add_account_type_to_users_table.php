<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Splits the governorate accounts from the staff of the main panel (#254). `governorate_account_key` equals the
 * governorate of a governorate account and is NULL for staff, and its unique index is what keeps it to one account
 * per governorate in the database itself (NULLs never collide).
 *
 * MySQL refuses a stored generated column over a base column whose foreign key may set it to NULL, so the key of
 * `governorate_id` becomes RESTRICT: a governorate is never deleted, it is deactivated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('fk_users_governorate');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('account_type', 12)->default('staff');
            $table->unsignedSmallInteger('governorate_account_key')->nullable()
                ->storedAs("IF(account_type = 'governorate', governorate_id, NULL)");
            $table->unique('governorate_account_key', 'uq_users_governorate_account');
            $table->foreign('governorate_id', 'fk_users_governorate')->references('id')->on('governorates')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('fk_users_governorate');
            $table->dropUnique('uq_users_governorate_account');
            $table->dropColumn(['governorate_account_key', 'account_type']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('governorate_id', 'fk_users_governorate')->references('id')->on('governorates')->nullOnDelete();
        });
    }
};
