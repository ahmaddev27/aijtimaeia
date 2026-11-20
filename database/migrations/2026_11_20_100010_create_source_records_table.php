<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('import_run_id');
            $table->string('source', 12);
            $table->string('source_file', 150);
            $table->string('sheet_name', 100);
            $table->unsignedInteger('row_number');
            $table->char('row_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->json('raw_data');
            $table->string('outcome', 20);
            $table->unsignedBigInteger('person_id')->nullable();
            $table->timestamps();

            $table->unique(['source', 'sheet_name', 'row_number'], 'uq_source_records_position');
            $table->index('row_hash', 'idx_source_records_row_hash');
            $table->index('person_id', 'idx_source_records_person');
            $table->index('import_run_id', 'idx_source_records_run');
            $table->foreign('import_run_id', 'fk_source_records_run')->references('id')->on('import_runs')->cascadeOnDelete();
            $table->foreign('person_id', 'fk_source_records_person')->references('id')->on('persons')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_records');
    }
};
