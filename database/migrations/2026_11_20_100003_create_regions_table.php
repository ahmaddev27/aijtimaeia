<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedSmallInteger('sector_id');
            $table->string('name', 150);
            $table->string('name_normalized', 150)->collation('utf8mb4_bin');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['sector_id', 'name_normalized'], 'uq_regions_sector_name');
            $table->foreign('sector_id', 'fk_regions_sector')
                ->references('id')->on('sectors')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regions');
    }
};
