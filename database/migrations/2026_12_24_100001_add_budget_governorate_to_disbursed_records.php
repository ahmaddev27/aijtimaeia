<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The governorate whose budget line a disbursement is charged to, when it is not the record's own (#359). Null means
 * the record's own governorate (or its fund), so no existing row changes.
 */
return new class extends Migration
{
    private const TABLES = [
        'case_studies' => ['fk_case_studies_budget_governorate', 'idx_case_studies_budget_governorate'],
        'external_cases' => ['fk_external_cases_budget_governorate', 'idx_external_cases_budget_governorate'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => [$foreign, $index]) {
            Schema::table($name, function (Blueprint $table) use ($foreign, $index) {
                $table->unsignedSmallInteger('budget_governorate_id')->nullable();
                $table->index('budget_governorate_id', $index);
                $table->foreign('budget_governorate_id', $foreign)->references('id')->on('governorates')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name => [$foreign, $index]) {
            Schema::table($name, function (Blueprint $table) use ($foreign, $index) {
                $table->dropForeign($foreign);
                $table->dropIndex($index);
                $table->dropColumn('budget_governorate_id');
            });
        }
    }
};
