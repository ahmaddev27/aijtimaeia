<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a user removed by hand and `persons:import` must not bring back: a cleared «هيئة القيادة» or «كشف النثرية»
 * flag, or a deleted imported role (#198). A flag has an empty source, title and committee key; a role carries the
 * same columns as its unique index on `person_roles`, so the import checks it with one in-memory key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_import_exclusions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('person_id');
            $table->string('kind', 12);
            $table->string('source', 12)->default('');
            $table->string('title_normalized', 190)->collation('utf8mb4_bin')->default('');
            $table->unsignedSmallInteger('committee_key')->default(0);
            $table->timestamps();

            $table->unique(['person_id', 'kind', 'source', 'title_normalized', 'committee_key'], 'uq_person_import_exclusions');
            $table->foreign('person_id', 'fk_person_import_exclusions_person')->references('id')->on('persons')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_import_exclusions');
    }
};
