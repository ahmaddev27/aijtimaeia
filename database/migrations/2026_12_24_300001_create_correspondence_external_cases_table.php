<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The humanitarian cases a correspondence lists, each with the amount, currency and person data it had when the
 * letter was created: the twin of `correspondence_case_studies` (no task: an external person has none). Additive:
 * no existing table is touched, and the study letters never read this one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correspondence_external_cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('correspondence_id');
            $table->unsignedBigInteger('external_case_id');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            // The person as the letter prints them, frozen with the letter: a later edit of the person or the case
            // never changes a reprint.
            $table->string('full_name', 255);
            $table->string('national_id', 20);
            $table->string('phone', 30)->nullable();
            $table->string('gender', 10)->nullable();

            // The pair is unique and its leading column serves "the cases of one correspondence".
            $table->unique(['correspondence_id', 'external_case_id'], 'uq_correspondence_external_cases_pair');
            // "The correspondences a case appears in".
            $table->index('external_case_id', 'idx_correspondence_external_cases_case');

            $table->foreign('correspondence_id', 'fk_correspondence_external_cases_correspondence')->references('id')->on('correspondences')->cascadeOnDelete();
            $table->foreign('external_case_id', 'fk_correspondence_external_cases_case')->references('id')->on('external_cases')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correspondence_external_cases');
    }
};
