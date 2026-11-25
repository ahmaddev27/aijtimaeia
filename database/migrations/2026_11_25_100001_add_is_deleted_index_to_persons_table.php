<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Soft-delete-aware person reports count "all people" from a covering index and subtract the soft-deleted ones.
    // A plain index on deleted_at would also join the search plans (`deleted_at IS NULL` matches almost every row),
    // so this is a functional index that only the exact expression `(deleted_at IS NOT NULL) = 1` can use.
    public function up(): void
    {
        DB::statement('CREATE INDEX idx_persons_is_deleted ON persons ((deleted_at IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::table('persons', fn ($table) => $table->dropIndex('idx_persons_is_deleted'));
    }
};
