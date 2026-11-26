<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The amount and its currency are entered when a study is marked as disbursed, so a pending or rejected study has
 * neither. Existing values stay as they are. No index covers these two columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->nullable()->change();
            $table->string('currency', 3)->nullable()->change();
        });
    }

    /**
     * Going back makes the columns required again, so a study without them gets a placeholder first: 0.00 USD. The
     * placeholder is a number nobody typed; only an emergency rollback should ever write it.
     */
    public function down(): void
    {
        DB::table('case_studies')->whereNull('amount')->update(['amount' => 0]);
        DB::table('case_studies')->whereNull('currency')->update(['currency' => 'USD']);

        Schema::table('case_studies', function (Blueprint $table): void {
            $table->decimal('amount', 12, 2)->nullable(false)->change();
            $table->string('currency', 3)->nullable(false)->change();
        });
    }
};
