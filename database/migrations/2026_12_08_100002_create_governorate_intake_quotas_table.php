<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governorate_intake_quotas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('governorate_id');
            // Always the first day of the month in business time.
            $table->date('period');
            $table->unsignedSmallInteger('quota');
            $table->unsignedBigInteger('set_by')->nullable();
            $table->timestamps();

            $table->unique(['governorate_id', 'period'], 'uq_intake_quotas_governorate_period');
            $table->index('set_by', 'idx_intake_quotas_set_by');
            $table->foreign('governorate_id', 'fk_intake_quotas_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('set_by', 'fk_intake_quotas_set_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('governorate_intake_quotas');
    }
};
