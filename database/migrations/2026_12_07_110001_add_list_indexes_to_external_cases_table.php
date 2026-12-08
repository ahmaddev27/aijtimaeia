<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The list of the external-cases screen: a user who reaches every governorate filters by stage or by period without a
 * governorate, which the (governorate, status, created_at) index cannot serve, and every page sorts by letter date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_cases', function (Blueprint $table) {
            $table->index('letter_date', 'idx_external_cases_letter_date');
            $table->index(['status', 'letter_date'], 'idx_external_cases_status_letter_date');
        });
    }

    public function down(): void
    {
        Schema::table('external_cases', function (Blueprint $table) {
            $table->dropIndex('idx_external_cases_status_letter_date');
            $table->dropIndex('idx_external_cases_letter_date');
        });
    }
};
