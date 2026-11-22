<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            // Q14: a person's edit history.
            $table->index(['subject_type', 'subject_id'], 'idx_activity_log_subject');
            // Q17: the audit screen, always bounded by a period.
            $table->index('causer_id', 'idx_activity_log_causer');
            $table->index('created_at', 'idx_activity_log_created_at');
            $table->index(['log_name', 'created_at'], 'idx_activity_log_name_created');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropIndex('idx_activity_log_subject');
            $table->dropIndex('idx_activity_log_causer');
            $table->dropIndex('idx_activity_log_created_at');
            $table->dropIndex('idx_activity_log_name_created');
        });
    }
};
