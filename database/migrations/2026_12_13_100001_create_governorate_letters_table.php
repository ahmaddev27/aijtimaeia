<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The letters a governorate sends to the committee (#255). A letter is immutable once saved: it carries a snapshot of
 * the names it lists, of the governorate and of the sender, so a reprint never changes. The two columns added to
 * member_requests tie a request to at most one letter and record when the committee finished processing it (#211 fills it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governorate_letters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('governorate_id');
            $table->unsignedInteger('letter_number');
            $table->unsignedSmallInteger('letter_year');
            $table->date('letter_date');
            $table->string('governorate_name', 100);
            $table->string('account_name', 100);
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('requests_count');
            $table->json('snapshot');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->unsignedBigInteger('opened_by')->nullable();
            $table->timestamps();

            $table->unique(['governorate_id', 'letter_year', 'letter_number'], 'uq_governorate_letters_number');
            $table->index(['governorate_id', 'created_at'], 'idx_governorate_letters_gov_created');
            $table->index('created_at', 'idx_governorate_letters_created');
            $table->index(['opened_at', 'created_at'], 'idx_governorate_letters_opened');
            $table->foreign('governorate_id', 'fk_governorate_letters_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('created_by', 'fk_governorate_letters_created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('opened_by', 'fk_governorate_letters_opened_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('member_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('letter_id')->nullable()->after('rejection_reason');
            $table->timestamp('processed_at')->nullable()->after('letter_id');
            $table->index(['letter_id', 'processed_at'], 'idx_member_requests_letter_processed');
            $table->foreign('letter_id', 'fk_member_requests_letter')->references('id')->on('governorate_letters')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('member_requests', function (Blueprint $table): void {
            $table->dropForeign('fk_member_requests_letter');
            $table->dropIndex('idx_member_requests_letter_processed');
            $table->dropColumn(['letter_id', 'processed_at']);
        });

        Schema::dropIfExists('governorate_letters');
    }
};
