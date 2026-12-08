<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per generation, so the page can list what each governorate was given, by date. Additive only: the batch of a
 * ticket is a new nullable column, and tickets made before this have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intake_ticket_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('governorate_id');
            // The month of the tickets: the first day of the month in business time.
            $table->date('period');
            $table->unsignedSmallInteger('ticket_count');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();

            // The history of a month, newest first.
            $table->index(['period', 'created_at'], 'idx_intake_batches_period_created');
            $table->index('governorate_id', 'idx_intake_batches_governorate');
            $table->index('created_by', 'idx_intake_batches_created_by');
            $table->foreign('governorate_id', 'fk_intake_batches_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('created_by', 'fk_intake_batches_created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->unsignedBigInteger('batch_id')->nullable()->after('created_by');
            $table->index('batch_id', 'idx_intake_tickets_batch');
            $table->foreign('batch_id', 'fk_intake_tickets_batch')->references('id')->on('intake_ticket_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('intake_tickets', function (Blueprint $table): void {
            $table->dropForeign('fk_intake_tickets_batch');
            $table->dropIndex('idx_intake_tickets_batch');
            $table->dropColumn('batch_id');
        });

        Schema::dropIfExists('intake_ticket_batches');
    }
};
