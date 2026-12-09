<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ticket history (#230). `last_failed_at` is the time of the latest wrong id typed on a ticket; with `failed_attempts`
 * it is all that is kept of a failed verification (the typed id itself is never stored). The index serves the list
 * filtered by the period of use inside one governorate and month. Additive: the column is nullable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->dateTime('last_failed_at')->nullable()->after('failed_attempts');
            $table->index(['governorate_id', 'period', 'used_at'], 'idx_intake_tickets_scope_used_at');
        });
    }

    public function down(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->dropIndex('idx_intake_tickets_scope_used_at');
            $table->dropColumn('last_failed_at');
        });
    }
};
