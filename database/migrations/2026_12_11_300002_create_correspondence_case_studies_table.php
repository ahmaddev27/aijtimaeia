<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The studies a correspondence lists, each with the amount, currency and person data it had when the letter was created. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correspondence_case_studies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('correspondence_id');
            $table->unsignedBigInteger('case_study_id');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            // The person as the letter prints them, frozen with the letter: a later edit of the person or the study
            // never changes a reprint.
            $table->string('full_name', 255);
            $table->string('national_id', 20);
            $table->string('phone', 30)->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('task', 255)->nullable();

            // The pair is unique and its leading column serves "the studies of one correspondence".
            $table->unique(['correspondence_id', 'case_study_id'], 'uq_correspondence_case_studies_pair');
            // "The correspondences a study appears in".
            $table->index('case_study_id', 'idx_correspondence_case_studies_study');

            $table->foreign('correspondence_id', 'fk_correspondence_case_studies_correspondence')->references('id')->on('correspondences')->cascadeOnDelete();
            $table->foreign('case_study_id', 'fk_correspondence_case_studies_study')->references('id')->on('case_studies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correspondence_case_studies');
    }
};
