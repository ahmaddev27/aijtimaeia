<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A governorate letter turns each of its requests into a pending case study at the moment it is sent (#211).
 * `member_requests.case_study_id` ties the request to its study (unique: a request makes exactly one study) and
 * `case_studies.sender_governorate_id` names the governorate that sent it, so the governorate portal can count the
 * studies of its letters (#281). Additive: two nullable columns with their keys; no existing row changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->unsignedSmallInteger('sender_governorate_id')->nullable()->after('sender_name');
            $table->index(['sender_governorate_id', 'status'], 'idx_case_studies_sender_governorate_status');
            $table->foreign('sender_governorate_id', 'fk_case_studies_sender_governorate')->references('id')->on('governorates')->restrictOnDelete();
        });

        Schema::table('member_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('case_study_id')->nullable()->after('letter_id');
            $table->unique('case_study_id', 'uq_member_requests_case_study');
            $table->foreign('case_study_id', 'fk_member_requests_case_study')->references('id')->on('case_studies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('member_requests', function (Blueprint $table): void {
            $table->dropForeign('fk_member_requests_case_study');
            $table->dropUnique('uq_member_requests_case_study');
            $table->dropColumn('case_study_id');
        });

        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropForeign('fk_case_studies_sender_governorate');
            $table->dropIndex('idx_case_studies_sender_governorate_status');
            $table->dropColumn('sender_governorate_id');
        });
    }
};
