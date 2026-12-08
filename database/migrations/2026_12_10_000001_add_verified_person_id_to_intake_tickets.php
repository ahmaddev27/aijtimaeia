<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A ticket is bound to the first national id that verifies on it (FR-INT-10), so one ticket can never open the
 * prefilled form of more than one person. Additive and nullable: tickets that exist already stay unbound.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->unsignedBigInteger('verified_person_id')->nullable()->after('used_request_id');
            $table->index('verified_person_id', 'idx_intake_tickets_verified_person');
            $table->foreign('verified_person_id', 'fk_intake_tickets_verified_person')->references('id')->on('persons')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->dropForeign('fk_intake_tickets_verified_person');
            $table->dropIndex('idx_intake_tickets_verified_person');
            $table->dropColumn('verified_person_id');
        });
    }
};
