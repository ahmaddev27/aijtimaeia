<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;


/**
 * The Excel import no longer asks for the family size, the housing type or the case description, so a study can be
 * stored without them. Existing values stay as they are. No index covers these three columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('family_size')->nullable()->change();
            $table->string('housing_type', 20)->nullable()->change();
            $table->text('case_description')->nullable()->change();
        });
    }

    /**
     * Going back makes the columns required again. A study without one of them cannot be given a value nobody typed,
     * so the rollback stops before it changes anything.
     */
    public function down(): void
    {
        $empty = DB::table('case_studies')
            ->where(fn ($query) => $query->whereNull('family_size')->orWhereNull('housing_type')->orWhereNull('case_description'))
            ->exists();

        if ($empty) {
            throw new RuntimeException('Cannot restore NOT NULL: some case studies have no family size, housing type or description. Fill them in first.');
        }

        Schema::table('case_studies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('family_size')->nullable(false)->change();
            $table->string('housing_type', 20)->nullable(false)->change();
            $table->text('case_description')->nullable(false)->change();
        });
    }
};
