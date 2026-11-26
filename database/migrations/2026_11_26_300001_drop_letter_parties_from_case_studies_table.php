<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The letter always prints the current letter settings (product owner decision, 2026-11-26), so a study no longer
 * keeps a copy of the addressee, the addressee's title or the signatory. No index covers these columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropColumn(['recipient_name', 'recipient_title', 'signatory_name']);
        });
    }

    /** The columns come back empty: the old copies are not recoverable. */
    public function down(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->string('recipient_name', 150)->nullable()->after('letter_date');
            $table->string('recipient_title', 150)->nullable()->after('recipient_name');
            $table->string('signatory_name', 150)->nullable()->after('recipient_title');
        });
    }
};
