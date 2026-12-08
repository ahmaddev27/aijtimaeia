<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-time tickets a structure member needs to file a request from the public link. The plain number is never
 * stored: `code_hmac` is the permanent record (admin search by number), `active_code_hmac` equals it only while the
 * ticket is active and is NULL after use, revoke or expiry, so a number returns to the pool without losing the record,
 * and `code_encrypted` lets an administrator view or export it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intake_tickets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('governorate_id');
            $table->date('period');
            $table->char('code_hmac', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('active_code_hmac', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->text('code_encrypted');
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->string('note', 200)->nullable();
            $table->string('status', 10)->default('active');
            $table->dateTime('used_at')->nullable();
            $table->unsignedBigInteger('used_person_id')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('revoked_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index('code_hmac', 'idx_intake_tickets_code_hmac');
            $table->unique('active_code_hmac', 'uq_intake_tickets_active_code_hmac');
            $table->index(['governorate_id', 'period', 'status'], 'idx_intake_tickets_scope_status');
            // The overview reads one month for every governorate; the first index leads with the governorate.
            $table->index(['period', 'governorate_id', 'status'], 'idx_intake_tickets_period_scope');
            $table->index('expires_at', 'idx_intake_tickets_expires_at');
            $table->index('used_person_id', 'idx_intake_tickets_used_person');
            $table->index('revoked_by', 'idx_intake_tickets_revoked_by');
            $table->index('created_by', 'idx_intake_tickets_created_by');

            $table->foreign('governorate_id', 'fk_intake_tickets_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('used_person_id', 'fk_intake_tickets_person')->references('id')->on('persons')->nullOnDelete();
            $table->foreign('revoked_by', 'fk_intake_tickets_revoked_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('created_by', 'fk_intake_tickets_created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intake_tickets');
    }
};
