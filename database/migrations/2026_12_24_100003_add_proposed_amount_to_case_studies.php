<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The amount a governorate proposes for a request (#373), kept on the study its letter makes. It is never the
 * approved figure: `amount` and `currency` stay what the committee records at the disbursement, and no report, budget
 * or total reads these two. Additive and nullable with no default, so the code that is still running keeps working and
 * every existing study stays as it is. No index: nothing filters or sorts by them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->decimal('proposed_amount', 12, 2)->nullable()->after('currency');
            $table->string('proposed_currency', 3)->nullable()->after('proposed_amount');
        });
    }

    public function down(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropColumn(['proposed_amount', 'proposed_currency']);
        });
    }
};
