<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The request a structure member files from the public link (FR-INT-09). It holds what the member typed, never a
 * national id: the person is known by `person_id`. `active_person_id` equals `person_id` while the request counts
 * toward the one request per member rule and is NULL once the rule is lifted for a new request (the super-admin
 * override of the review PR), so the unique index enforces the rule in the database even for two simultaneous submits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('governorate_id');
            $table->unsignedBigInteger('person_id');
            $table->unsignedBigInteger('active_person_id')->nullable();
            $table->unsignedBigInteger('ticket_id');
            $table->string('status', 10)->default('pending');

            $table->string('full_name', 190);
            $table->string('gender', 10);
            $table->date('birth_date')->nullable();
            $table->string('marital_status', 20);
            $table->string('address')->nullable();
            $table->string('phone_primary', 30)->nullable();

            $table->string('task_title')->nullable();
            $table->unsignedSmallInteger('family_size');
            $table->string('housing_type', 20);
            $table->string('housing_condition')->nullable();
            $table->decimal('rent_amount', 12, 2)->nullable();
            $table->string('rent_currency', 3)->nullable();
            $table->text('case_description');

            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $this->addIndexes($table);
            $this->addForeignKeys($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_requests');
    }

    private function addIndexes(Blueprint $table): void
    {
        $table->unique('active_person_id', 'uq_member_requests_active_person');
        $table->unique('ticket_id', 'uq_member_requests_ticket');
        // The review list of one governorate by status, newest first; and the same list across governorates.
        $table->index(['governorate_id', 'status', 'created_at'], 'idx_member_requests_gov_status_created');
        $table->index(['status', 'created_at'], 'idx_member_requests_status_created');
        $table->index('person_id', 'idx_member_requests_person');
        $table->index('reviewed_by', 'idx_member_requests_reviewed_by');
    }

    private function addForeignKeys(Blueprint $table): void
    {
        $table->foreign('governorate_id', 'fk_member_requests_governorate')->references('id')->on('governorates')->restrictOnDelete();
        $table->foreign('person_id', 'fk_member_requests_person')->references('id')->on('persons')->restrictOnDelete();
        $table->foreign('ticket_id', 'fk_member_requests_ticket')->references('id')->on('intake_tickets')->restrictOnDelete();
        $table->foreign('reviewed_by', 'fk_member_requests_reviewed_by')->references('id')->on('users')->nullOnDelete();
    }
};
