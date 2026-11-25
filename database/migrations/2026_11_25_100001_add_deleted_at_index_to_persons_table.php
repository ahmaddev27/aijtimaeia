<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Soft-delete-aware person reports count "all people" from a covering index and subtract the soft-deleted ones;
    // without this index the soft-deleted side would read the whole table.
    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->index('deleted_at', 'idx_persons_deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->dropIndex('idx_persons_deleted_at');
        });
    }
};
