<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The saved lists («الكشوفات المحفوظة»): a named list, the worksheets it was read from and their rows as the file
 * wrote them. Additive: three new tables, no existing table is touched. A row is either tied to a person of the
 * registry (`person_id` with `link_source`) or waits (`wait_reason`), never both and never neither.
 */
return new class extends Migration
{
    /**
     * A foreign key locks its parent table for a moment. Behind a long query that lock would wait and hold up everybody
     * who opens a person, so it gives up after a few seconds instead.
     */
    public function up(): void
    {
        DB::statement('SET SESSION lock_wait_timeout = 5');

        try {
            $this->createLists();
            $this->createFiles();
            $this->createRows();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = DEFAULT');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_list_rows');
        Schema::dropIfExists('saved_list_files');
        Schema::dropIfExists('saved_lists');
    }

    private function createLists(): void
    {
        Schema::create('saved_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            // Binary: two names are the same only when their normalised form is, byte for byte.
            $table->string('name_key', 150)->collation('utf8mb4_bin');
            $table->string('kind', 20)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique('name_key', 'uq_saved_lists_name');
            $table->index('created_by', 'idx_saved_lists_created_by');

            $table->foreign('created_by', 'fk_saved_lists_created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    private function createFiles(): void
    {
        Schema::create('saved_list_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('saved_list_id');
            $table->char('file_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('sheet_index');
            $table->string('file_name', 190);
            $table->unsignedInteger('rows_count')->default(0);
            $table->unsignedInteger('ignored_count')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            // One worksheet of one file is saved once.
            $table->unique(['file_sha256', 'sheet_index'], 'uq_saved_list_files_sheet');
            $table->index('saved_list_id', 'idx_saved_list_files_list');
            $table->index('created_by', 'idx_saved_list_files_created_by');

            $table->foreign('saved_list_id', 'fk_saved_list_files_list')->references('id')->on('saved_lists')->cascadeOnDelete();
            $table->foreign('created_by', 'fk_saved_list_files_created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    private function createRows(): void
    {
        Schema::create('saved_list_rows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('saved_list_id');
            $table->unsignedBigInteger('saved_list_file_id');
            $table->unsignedInteger('row_number');
            $this->addFileValues($table);
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('link_source', 10)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('wait_reason', 30)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->timestamps();

            $this->addRowKeys($table);
        });
    }

    private function addFileValues(Blueprint $table): void
    {
        $table->string('name', 190)->nullable();
        $table->string('search_name', 255)->default('');
        $table->string('national_id', 12)->charset('ascii')->collation('ascii_bin')->nullable();
        $table->string('national_id_text', 40)->nullable();
        $table->string('phone_text', 60)->nullable();
        $table->date('event_date')->nullable();
        $table->string('event_date_text', 40)->nullable();
        $table->string('task_text', 150)->nullable();
        $table->string('governorate_text', 100)->nullable();
        $table->json('cut_fields')->nullable();
    }

    private function addRowKeys(Blueprint $table): void
    {
        $table->unique(['saved_list_file_id', 'row_number'], 'uq_saved_list_rows_row');
        $table->index('saved_list_id', 'idx_saved_list_rows_list');
        $table->index(['saved_list_id', 'wait_reason'], 'idx_saved_list_rows_waiting');
        $table->index('person_id', 'idx_saved_list_rows_person');

        $table->foreign('saved_list_id', 'fk_saved_list_rows_list')->references('id')->on('saved_lists')->cascadeOnDelete();
        $table->foreign('saved_list_file_id', 'fk_saved_list_rows_file')->references('id')->on('saved_list_files')->cascadeOnDelete();
        $table->foreign('person_id', 'fk_saved_list_rows_person')->references('id')->on('persons')->restrictOnDelete();
    }
};
