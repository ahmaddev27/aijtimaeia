<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The batches list filters by year alone (and reads newest first by id, which every InnoDB secondary index carries),
 * and the unique key leads with the number, so a year filter would otherwise scan the table. Additive: one index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('external_case_batches', function (Blueprint $table) {
            $table->index('batch_year', 'idx_external_case_batches_year');
        });
    }

    public function down(): void
    {
        Schema::table('external_case_batches', function (Blueprint $table) {
            $table->dropIndex('idx_external_case_batches_year');
        });
    }
};
