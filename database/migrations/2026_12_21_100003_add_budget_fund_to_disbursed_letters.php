<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The fund a disbursement is charged to (#276). Null means the record's own governorate, so no existing row changes.
 */
return new class extends Migration
{
    private const TABLES = [
        'case_studies' => ['fk_case_studies_budget_fund', 'idx_case_studies_budget_fund'],
        'external_cases' => ['fk_external_cases_budget_fund', 'idx_external_cases_budget_fund'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => [$foreign, $index]) {
            Schema::table($name, function (Blueprint $table) use ($foreign, $index) {
                $table->unsignedBigInteger('budget_fund_id')->nullable();
                $table->index('budget_fund_id', $index);
                $table->foreign('budget_fund_id', $foreign)->references('id')->on('budget_funds')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name => [$foreign, $index]) {
            Schema::table($name, function (Blueprint $table) use ($foreign, $index) {
                $table->dropForeign($foreign);
                $table->dropIndex($index);
                $table->dropColumn('budget_fund_id');
            });
        }
    }
};
