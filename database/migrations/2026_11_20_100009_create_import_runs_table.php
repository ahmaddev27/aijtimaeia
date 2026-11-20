<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COUNTERS = [
        'rows_read', 'rows_skipped_unchanged', 'rows_rejected', 'persons_created', 'persons_merged',
        'duplicate_id_groups', 'invalid_ids', 'missing_ids', 'phones_discarded', 'lookups_created', 'reviews_created',
    ];

    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 12)->default('running');
            $table->unsignedBigInteger('started_by')->nullable();
            $table->json('files');
            foreach (self::COUNTERS as $counter) {
                $table->unsignedInteger($counter)->default(0);
            }
            $table->json('stats')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'started_at'], 'idx_import_runs_status');
            $table->index('started_by', 'idx_import_runs_started_by');
            $table->foreign('started_by', 'fk_import_runs_started_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
    }
};
