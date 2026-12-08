<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sending party of a study (issue #246): a committee from the lookup or a typed name. `sender_name` is the name
 * printed on the letter, copied when the study is saved, so renaming a committee later never changes a printed letter.
 * Existing studies keep all three columns NULL and print no «من» line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->string('sender_type', 20)->nullable()->after('task_title');
            $table->unsignedSmallInteger('sender_committee_id')->nullable()->after('sender_type');
            $table->string('sender_name', 150)->nullable()->after('sender_committee_id');

            $table->index('sender_committee_id', 'idx_case_studies_sender_committee');
            $table->index('sender_type', 'idx_case_studies_sender_type');
            $table->foreign('sender_committee_id', 'fk_case_studies_sender_committee')->references('id')->on('committees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('case_studies', function (Blueprint $table): void {
            $table->dropForeign('fk_case_studies_sender_committee');
            $table->dropIndex('idx_case_studies_sender_committee');
            $table->dropIndex('idx_case_studies_sender_type');
            $table->dropColumn(['sender_type', 'sender_committee_id', 'sender_name']);
        });
    }
};
