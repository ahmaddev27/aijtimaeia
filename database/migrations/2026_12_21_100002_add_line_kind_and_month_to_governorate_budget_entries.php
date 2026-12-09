<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A ledger line now belongs to a budget line (a governorate or a fund), has a kind (monthly amount or extra balance)
 * and a budget month (the first day of the month it counts for). Existing lines become monthly amounts of the month
 * of their date. `budget_month` stays nullable so the column can be added to a table that already has rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('governorate_budget_entries', function (Blueprint $table) {
            $table->unsignedSmallInteger('governorate_id')->nullable()->change();
            $table->unsignedBigInteger('budget_fund_id')->nullable()->after('governorate_id');
            $table->string('kind', 10)->default('monthly')->after('currency');
            $table->date('budget_month')->nullable()->after('kind');
        });

        DB::statement("UPDATE governorate_budget_entries SET budget_month = DATE_FORMAT(entry_date, '%Y-%m-01') WHERE budget_month IS NULL");

        Schema::table('governorate_budget_entries', function (Blueprint $table) {
            // The month report and the carry-over read the ledger of one currency up to a month; the index covers both
            // sums, so the ledger table itself is never read for them.
            $table->index(['currency', 'budget_month', 'governorate_id', 'budget_fund_id', 'kind', 'amount'], 'idx_budget_entries_month');
            // The ledger page of one fund, newest first.
            $table->index(['budget_fund_id', 'entry_date'], 'idx_budget_entries_fund_date');
            $table->foreign('budget_fund_id', 'fk_budget_entries_fund')->references('id')->on('budget_funds')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // A line of a fund has no governorate: drop it, so no row is left with neither.
        DB::table('governorate_budget_entries')->whereNotNull('budget_fund_id')->delete();

        Schema::table('governorate_budget_entries', function (Blueprint $table) {
            $table->dropForeign('fk_budget_entries_fund');
            $table->dropIndex('idx_budget_entries_month');
            $table->dropIndex('idx_budget_entries_fund_date');
            $table->dropColumn(['budget_fund_id', 'kind', 'budget_month']);
        });
    }
};
