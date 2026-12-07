<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The governorate a user works for; it limits what the external-cases section shows them. Empty means none. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('governorate_id')->nullable();
            $table->index('governorate_id', 'idx_users_governorate');
            $table->foreign('governorate_id', 'fk_users_governorate')->references('id')->on('governorates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('fk_users_governorate');
            $table->dropIndex('idx_users_governorate');
            $table->dropColumn('governorate_id');
        });
    }
};
