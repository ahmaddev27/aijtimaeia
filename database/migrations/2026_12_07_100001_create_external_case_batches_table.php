<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A batch (كشف) groups the governorate-approved requests of one governorate that are sent to the committee together.
 * This migration only creates the table; the batch feature itself comes with its own issue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_case_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('batch_number');
            $table->unsignedSmallInteger('batch_year');
            $table->unsignedSmallInteger('governorate_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['batch_number', 'batch_year'], 'uq_external_case_batches_number_year');
            $table->index(['governorate_id', 'created_at'], 'idx_external_case_batches_gov_created');
            $table->index('created_by', 'idx_external_case_batches_created_by');

            $table->foreign('governorate_id', 'fk_external_case_batches_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('created_by', 'fk_external_case_batches_created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_case_batches');
    }
};
