<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The batches list filters by year alone (and reads newest first by id, which every InnoDB secondary index carries),
 * and the unique key leads with the number, so a year filter would otherwise scan the table. A governorate's list reads
 * newest first by id too, and `(governorate_id, created_at)` cannot give that order, so `(governorate_id, id)` replaces it (nothing
 * orders by created_at). Only indexes change, no column or row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_case_batches', function (Blueprint $table) {
            $table->index('batch_year', 'idx_external_case_batches_year');
            $table->index(['governorate_id', 'id'], 'idx_external_case_batches_gov_id');
            $table->dropIndex('idx_external_case_batches_gov_created');
        });
    }

    public function down(): void
    {
        Schema::table('external_case_batches', function (Blueprint $table) {
            $table->dropIndex('idx_external_case_batches_year');
            $table->index(['governorate_id', 'created_at'], 'idx_external_case_batches_gov_created');
            $table->dropIndex('idx_external_case_batches_gov_id');
        });
    }
};
