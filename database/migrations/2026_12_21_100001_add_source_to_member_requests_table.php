<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cases a governorate adds itself (#263), by the national id or from an Excel file, are saved as accepted with no
 * ticket. `ticket_id` becomes optional (the unique key allows many NULLs) and `source` tells where a row came from
 * (`link`, `manual`, `import`). Additive: no row changes, every existing row gets `link`.
 *
 * The one-request-per-member rule of the public link counts link rows only, so `idx_member_requests_person` is replaced
 * by (`person_id`, `source`): it serves that check and the "open request" check, and still leads with `person_id` for
 * the foreign key. A row added by the governorate leaves `active_person_id` empty, so it neither hits nor holds the
 * unique key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('ticket_id')->nullable()->change();
            $table->string('source', 10)->default('link')->after('status');
            $table->index(['person_id', 'source'], 'idx_member_requests_person_source');
        });

        Schema::table('member_requests', function (Blueprint $table): void {
            $table->dropIndex('idx_member_requests_person');
        });
    }

    public function down(): void
    {
        // `ticket_id` stays nullable: rows added by a governorate have no ticket, so NOT NULL could not come back.
        Schema::table('member_requests', function (Blueprint $table): void {
            $table->index('person_id', 'idx_member_requests_person');
        });

        Schema::table('member_requests', function (Blueprint $table): void {
            $table->dropIndex('idx_member_requests_person_source');
            $table->dropColumn('source');
        });
    }
};
