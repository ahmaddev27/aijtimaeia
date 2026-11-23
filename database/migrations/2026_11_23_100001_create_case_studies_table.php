<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_studies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('person_id');
            $table->unsignedInteger('outgoing_number');
            $table->unsignedSmallInteger('outgoing_year');
            $table->date('letter_date');
            $table->string('recipient_name', 150);
            $table->string('recipient_title', 150)->default('');
            $table->string('signatory_name', 150);
            $table->json('person_snapshot');
            $table->unsignedSmallInteger('governorate_id')->nullable();
            $table->string('task_title')->nullable();
            $table->unsignedSmallInteger('family_size');
            $table->string('housing_type', 20);
            $table->string('housing_condition')->nullable();
            $table->decimal('rent_amount', 12, 2)->nullable();
            $table->string('rent_currency', 3)->nullable();
            $table->text('case_description');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('status', 12)->default('pending');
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
        Schema::dropIfExists('case_studies');
    }

    private function addIndexes(Blueprint $table): void
    {
        $table->unique(['outgoing_number', 'outgoing_year'], 'uq_case_studies_outgoing');
        $table->index(['person_id', 'status'], 'idx_case_studies_person_status');
        $table->index(['status', 'created_at'], 'idx_case_studies_status_created');
        $table->index(['governorate_id', 'status', 'letter_date'], 'idx_case_studies_gov_status_date');
        $table->index('disbursed_at', 'idx_case_studies_disbursed_at');
        $table->index('rejected_at', 'idx_case_studies_rejected_at');
        $table->index('letter_date', 'idx_case_studies_letter_date');
        $table->index(['created_by', 'created_at'], 'idx_case_studies_created_by');
        $table->index('updated_by', 'idx_case_studies_updated_by');
        $table->index('disbursed_by', 'idx_case_studies_disbursed_by');
        $table->index('rejected_by', 'idx_case_studies_rejected_by');
    }

    private function addForeignKeys(Blueprint $table): void
    {
        $table->foreign('person_id', 'fk_case_studies_person')->references('id')->on('persons')->restrictOnDelete();
        $table->foreign('governorate_id', 'fk_case_studies_governorate')->references('id')->on('governorates')->nullOnDelete();
        $table->foreign('disbursed_by', 'fk_case_studies_disbursed_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('rejected_by', 'fk_case_studies_rejected_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('created_by', 'fk_case_studies_created_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('updated_by', 'fk_case_studies_updated_by')->references('id')->on('users')->nullOnDelete();
    }
};
