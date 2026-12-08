<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two changes to the tickets once the public link exists:
 * - `used_request_id` links a used ticket to the request it was spent on.
 * - The daily release reads the expired tickets that still hold a number. The old `expires_at` index also held every
 *   historical expired ticket, which keeps growing; (`active_code_hmac`, `expires_at`) lets the query read only the
 *   rows that hold a number (a NULL hash is not in the range) and test the expiry in the same index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->unsignedBigInteger('used_request_id')->nullable()->after('used_person_id');
            $table->index('used_request_id', 'idx_intake_tickets_used_request');
            $table->foreign('used_request_id', 'fk_intake_tickets_request')->references('id')->on('member_requests')->nullOnDelete();
            $table->index(['active_code_hmac', 'expires_at'], 'idx_intake_tickets_release');
            $table->dropIndex('idx_intake_tickets_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->index('expires_at', 'idx_intake_tickets_expires_at');
            $table->dropIndex('idx_intake_tickets_release');
            $table->dropForeign('fk_intake_tickets_request');
            $table->dropIndex('idx_intake_tickets_used_request');
            $table->dropColumn('used_request_id');
        });
    }
};
