<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The next outgoing number reads `max(outgoing_number)` of one year (#327). The unique key is led by the number, so
 * that query walked it; with the year first the maximum is the last entry of the year's range. Index only: no column,
 * no row and no key changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->index(['outgoing_year', 'outgoing_number'], 'idx_case_studies_outgoing_year_number');
        });
    }

    public function down(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropIndex('idx_case_studies_outgoing_year_number');
        });
    }
};
