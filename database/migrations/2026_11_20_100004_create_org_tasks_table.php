<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('org_tasks', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 190);
            $table->string('name_normalized', 190)->collation('utf8mb4_bin');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('name_normalized', 'uq_org_tasks_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('org_tasks');
    }
};
