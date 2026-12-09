<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The governorate portal's home page counts the studies its letters made, for one month (#281): the studies of one
 * sender governorate in a range of creation dates, grouped by status. Index only: no column, no row and no key changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->index(['sender_governorate_id', 'created_at', 'status'], 'idx_case_studies_sender_governorate_created');
        });
    }

    public function down(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropIndex('idx_case_studies_sender_governorate_created');
        });
    }
};
