<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->charset('ascii')->collation('ascii_bin')->after('id');
            $table->boolean('is_active')->default(true)->after('password');
            $table->boolean('two_factor_exempt')->default(false)->after('is_active');
            $table->boolean('must_change_password')->default(false)->after('two_factor_exempt');
            $table->json('ui_preferences')->nullable()->after('must_change_password');
            $table->dateTime('last_login_at')->nullable()->after('ui_preferences');
            $table->foreignId('created_by')->nullable()->after('last_login_at')
                ->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });

        // Rows created before this migration get a placeholder login name derived from the id.
        DB::table('users')->whereNull('username')->update(['username' => DB::raw("CONCAT('user', id)")]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->charset('ascii')->collation('ascii_bin')->change();
            $table->unique('username', 'uq_users_username');
            $table->string('email', 190)->nullable()->change();
            $table->dropColumn('email_verified_at');
        });

        Schema::dropIfExists('password_reset_tokens');
    }

    public function down(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->dropUnique('uq_users_username');
            $table->dropConstrainedForeignId('created_by');
            $table->dropSoftDeletes();
            $table->dropColumn(['username', 'is_active', 'two_factor_exempt', 'must_change_password', 'ui_preferences', 'last_login_at']);
        });
    }
};
