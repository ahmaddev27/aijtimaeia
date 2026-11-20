<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('status', 12)->default('open');
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('field', 40)->nullable();
            $table->string('existing_value', 500)->nullable();
            $table->string('incoming_value', 500)->nullable();
            $table->string('existing_source', 12)->nullable();
            $table->string('incoming_source', 12)->nullable();
            $table->unsignedBigInteger('import_run_id')->nullable();
            $table->unsignedBigInteger('source_record_id')->nullable();
            $table->char('review_key', 40)->charset('ascii')->collation('ascii_bin');
            $table->string('resolution', 20)->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();

            $this->addIndexes($table);
            $this->addForeignKeys($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_reviews');
    }

    private function addIndexes(Blueprint $table): void
    {
        $table->unique('review_key', 'uq_data_reviews_key');
        $table->index(['status', 'type'], 'idx_data_reviews_status_type');
        $table->index('person_id', 'idx_data_reviews_person');
        $table->index('import_run_id', 'idx_data_reviews_run');
        $table->index('source_record_id', 'idx_data_reviews_source_record');
        $table->index('resolved_by', 'idx_data_reviews_resolved_by');
    }

    private function addForeignKeys(Blueprint $table): void
    {
        $table->foreign('person_id', 'fk_data_reviews_person')->references('id')->on('persons')->nullOnDelete();
        $table->foreign('import_run_id', 'fk_data_reviews_run')->references('id')->on('import_runs')->nullOnDelete();
        $table->foreign('source_record_id', 'fk_data_reviews_source_record')->references('id')->on('source_records')->nullOnDelete();
        $table->foreign('resolved_by', 'fk_data_reviews_resolved_by')->references('id')->on('users')->nullOnDelete();
    }
};
