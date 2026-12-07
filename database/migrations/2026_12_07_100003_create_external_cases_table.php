<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_person_id');
            // A copy of the person's governorate, so a list is filtered by one indexed column of this table.
            $table->unsignedSmallInteger('governorate_id');
            $table->unsignedInteger('outgoing_number');
            $table->unsignedSmallInteger('outgoing_year');
            $table->date('letter_date');
            $table->json('person_snapshot');
            $table->string('signatory_name', 150)->nullable();
            $table->unsignedSmallInteger('family_size');
            $table->string('housing_type', 20);
            $table->string('housing_condition')->nullable();
            $table->decimal('rent_amount', 12, 2)->nullable();
            $table->string('rent_currency', 3)->nullable();
            $table->text('case_description');
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('status', 24)->default('pending_governorate');
            $table->dateTime('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->dateTime('disbursed_at')->nullable();
            $table->unsignedBigInteger('disbursed_by')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->unsignedBigInteger('rejected_by')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $this->addIndexes($table);
            $this->addForeignKeys($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_cases');
    }

    private function addIndexes(Blueprint $table): void
    {
        $table->unique(['outgoing_number', 'outgoing_year'], 'uq_external_cases_outgoing');
        $table->index(['governorate_id', 'status', 'created_at'], 'idx_external_cases_gov_status_created');
        $table->index(['external_person_id', 'status'], 'idx_external_cases_person_status');
        $table->index('batch_id', 'idx_external_cases_batch');
        $table->index('reviewed_by', 'idx_external_cases_reviewed_by');
        $table->index('disbursed_by', 'idx_external_cases_disbursed_by');
        $table->index('rejected_by', 'idx_external_cases_rejected_by');
        $table->index('created_by', 'idx_external_cases_created_by');
        $table->index('updated_by', 'idx_external_cases_updated_by');
    }

    private function addForeignKeys(Blueprint $table): void
    {
        $table->foreign('external_person_id', 'fk_external_cases_person')->references('id')->on('external_persons')->restrictOnDelete();
        $table->foreign('governorate_id', 'fk_external_cases_governorate')->references('id')->on('governorates')->restrictOnDelete();
        $table->foreign('batch_id', 'fk_external_cases_batch')->references('id')->on('external_case_batches')->restrictOnDelete();
        $table->foreign('reviewed_by', 'fk_external_cases_reviewed_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('disbursed_by', 'fk_external_cases_disbursed_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('rejected_by', 'fk_external_cases_rejected_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('created_by', 'fk_external_cases_created_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('updated_by', 'fk_external_cases_updated_by')->references('id')->on('users')->nullOnDelete();
    }
};
