<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governorates', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('name', 100);
            $table->string('name_normalized', 100)->collation('utf8mb4_bin');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('name_normalized', 'uq_governorates_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('governorates');
    }
};
