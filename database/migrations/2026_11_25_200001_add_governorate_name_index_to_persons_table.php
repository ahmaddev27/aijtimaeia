<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // #48: a far page of one governorate sorted by name (WHERE governorate_id = ? AND deleted_at IS NULL
    // ORDER BY full_name, id LIMIT n OFFSET m) read and sorted every row of the governorate through
    // idx_persons_structure, 0.5 s at offset 8000 on 100K people. In this order the index returns the rows already sorted.
    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->index(['governorate_id', 'full_name', 'deleted_at'], 'idx_persons_gov_name');
        });
    }

    public function down(): void
    {
        Schema::table('persons', fn (Blueprint $table) => $table->dropIndex('idx_persons_gov_name'));
    }
};
