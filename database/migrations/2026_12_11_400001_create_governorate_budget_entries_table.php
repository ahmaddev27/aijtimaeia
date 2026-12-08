<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ledger of the governorate budgets (#248): an allocation is a positive row, a correction is a new negative row.
 * Rows are never updated or deleted. What was spent is not stored here: it is summed live from the disbursed letters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governorate_budget_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('governorate_id');
            $table->string('currency', 3);
            $table->decimal('amount', 12, 2);
            $table->date('entry_date');
            $table->string('note', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            // The report sums amount per (governorate, currency) inside a period; amount is the last column so the
            // index covers the whole query and the ledger table is never read for it.
            $table->index(['governorate_id', 'currency', 'entry_date', 'amount'], 'idx_budget_entries_report');
            // The ledger page of one governorate, newest first.
            $table->index(['governorate_id', 'entry_date'], 'idx_budget_entries_gov_date');
            $table->index('created_by', 'idx_budget_entries_created_by');

            $table->foreign('governorate_id', 'fk_budget_entries_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('created_by', 'fk_budget_entries_created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('governorate_budget_entries');
    }
};
