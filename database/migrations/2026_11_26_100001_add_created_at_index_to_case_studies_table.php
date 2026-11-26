<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The dashboard counts the studies created in the last 12 months from this range; the only other index that
    // ends in created_at starts with status or created_by, so it cannot serve a range on its own.
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table) {
            $table->index('created_at', 'idx_case_studies_created_at');
        });
    }

    public function down(): void
    {
        Schema::table('case_studies', fn (Blueprint $table) => $table->dropIndex('idx_case_studies_created_at'));
    }
};
