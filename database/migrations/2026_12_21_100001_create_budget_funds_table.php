<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The funds of the monthly budget report (#276): budget lines that are not a governorate. They are added and switched
 * off, never deleted, because a ledger line or a disbursement may name them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_funds', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('name', 'uq_budget_funds_name');
            // The report lists the funds in this order, the disbursement select the active ones.
            $table->index(['is_active', 'sort_order'], 'idx_budget_funds_active_order');
        });

        $now = now();
        DB::table('budget_funds')->insert([
            ['name' => 'اللجان المركزية', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'صندوق الطوارئ', 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_funds');
    }
};
