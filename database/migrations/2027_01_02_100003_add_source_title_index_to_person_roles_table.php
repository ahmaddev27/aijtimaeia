<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The task filter and the fill command find the holders of one role; no other index starts with the source.
    public function up(): void
    {
        Schema::table('person_roles', function (Blueprint $table) {
            $table->index(['source', 'title_normalized', 'person_id'], 'idx_person_roles_source_title');
        });
    }

    public function down(): void
    {
        Schema::table('person_roles', function (Blueprint $table) {
            $table->dropIndex('idx_person_roles_source_title');
        });
    }
};
