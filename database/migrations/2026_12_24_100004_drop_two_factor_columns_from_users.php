<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #380: two-factor authentication is gone, so its four columns on `users` are dropped. None of the accounts had a
 * secret set up when this was written.
 *
 * Deploy order: the new code goes live first and runs this migration afterwards. The code never selects, inserts,
 * hides or casts these columns, so it works both before the drop (the columns keep their defaults) and after it.
 *
 * down() restores the columns empty (a secret that was dropped cannot come back): the exemption flag is false for
 * everybody, the others are NULL. The columns are added without a position.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropColumns('users', [
            'two_factor_exempt',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('two_factor_exempt')->default(false);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });
    }
};
