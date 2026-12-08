<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per imported Excel file (issue #253). `file_sha256` is unique, so the same file can never be imported
 * twice; the row keeps no cell value and no file name. `case_studies.import_id` links every study to its file, so
 * the list can show one import (the filter is served by `idx_case_studies_import`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_study_imports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->char('file_sha256', 64);
            $table->unsignedSmallInteger('rows_count');
            $table->timestamp('created_at')->useCurrent();

            $table->unique('file_sha256', 'uq_case_study_imports_file_sha256');
            $table->index('user_id', 'idx_case_study_imports_user');
            $table->foreign('user_id', 'fk_case_study_imports_user')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('case_studies', function (Blueprint $table): void {
            $table->unsignedBigInteger('import_id')->nullable()->after('sender_name');

            $table->index('import_id', 'idx_case_studies_import');
            $table->foreign('import_id', 'fk_case_studies_import')->references('id')->on('case_study_imports')->restrictOnDelete();
        });

        // The new foreign key rebuilds the table, which drops its index statistics. Refresh them now so the save and the
        // letter queries of the single-study screens keep the plans they had before this migration.
        DB::getDriverName() === 'mysql' && DB::select('ANALYZE TABLE case_studies');
    }

    public function down(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropForeign('fk_case_studies_import');
            $table->dropIndex('idx_case_studies_import');
            $table->dropColumn('import_id');
        });

        Schema::dropIfExists('case_study_imports');
    }
};
