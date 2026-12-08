<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A correspondence (مراسلة) is a letter asking to disburse one study (individual) or several studies of one
 * governorate and one currency (group). It takes its outgoing number from the same series as the case-study
 * letters, and it stores the recipient and the signatories as they were when it was created, so a reprint
 * never changes (#247).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correspondences', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12);
            $table->unsignedInteger('outgoing_number');
            $table->unsignedSmallInteger('outgoing_year');
            $table->date('letter_date');
            $table->unsignedSmallInteger('governorate_id')->nullable();
            // The name as it was when the letter was made, so a renamed governorate does not change a reprint.
            $table->string('governorate_name', 100)->nullable();
            $table->string('currency', 3);
            $table->decimal('total_amount', 14, 2);
            $table->unsignedSmallInteger('studies_count');
            $table->text('reason')->nullable();
            $table->string('recipient_name', 150);
            $table->string('recipient_title', 150)->default('');
            $table->string('signatory_name', 150);
            $table->string('signatory_title', 150)->default('');
            $table->string('second_signatory_name', 150)->default('');
            $table->string('second_signatory_title', 150)->default('');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['outgoing_number', 'outgoing_year'], 'uq_correspondences_outgoing');
            $table->index('governorate_id', 'idx_correspondences_governorate');
            $table->index('created_by', 'idx_correspondences_created_by');

            $table->foreign('governorate_id', 'fk_correspondences_governorate')->references('id')->on('governorates')->nullOnDelete();
            $table->foreign('created_by', 'fk_correspondences_created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correspondences');
    }
};
