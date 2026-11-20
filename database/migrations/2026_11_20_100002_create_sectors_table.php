<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sectors', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->unsignedSmallInteger('governorate_id');
            $table->string('name', 100);
            $table->string('name_normalized', 100)->collation('utf8mb4_bin');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['governorate_id', 'name_normalized'], 'uq_sectors_gov_name');
            $table->foreign('governorate_id', 'fk_sectors_governorate')
                ->references('id')->on('governorates')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sectors');
    }
};
