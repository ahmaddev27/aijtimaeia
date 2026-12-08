<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The dashboard totals of the humanitarian-cases section (#207): what was disbursed and what was rejected in a
 * month, found by the moment of the decision like the structure's own `disbursed_at` and `rejected_at` indexes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_cases', function (Blueprint $table) {
            $table->index('disbursed_at', 'idx_external_cases_disbursed_at');
            $table->index('rejected_at', 'idx_external_cases_rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('external_cases', function (Blueprint $table) {
            $table->dropIndex('idx_external_cases_rejected_at');
            $table->dropIndex('idx_external_cases_disbursed_at');
        });
    }
};
