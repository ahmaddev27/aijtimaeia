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
     * Going back makes the columns required again, so a study without them gets a placeholder first: one member, a
     * home of their own and an empty description. The placeholders are values nobody typed; only an emergency
     * rollback should ever write them.
     */
    public function down(): void
    {
        DB::table('case_studies')->whereNull('family_size')->update(['family_size' => 1]);
        DB::table('case_studies')->whereNull('housing_type')->update(['housing_type' => 'owned']);
        DB::table('case_studies')->whereNull('case_description')->update(['case_description' => '']);

        Schema::table('case_studies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('family_size')->nullable(false)->change();
            $table->string('housing_type', 20)->nullable(false)->change();
            $table->text('case_description')->nullable(false)->change();
        });
    }
};
