<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People outside the organisational structure. A table of its own, with no key to `persons`: the two registries
 * never mix, and the only link between them is the national id check at the first step of the add form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_persons', function (Blueprint $table) {
            $table->id();
            $table->string('national_id', 12)->charset('ascii')->collation('ascii_bin');
            $table->string('id_status', 20)->default('valid');
            $table->string('full_name', 190);
            $table->string('search_name', 255)->collation('utf8mb4_0900_ai_ci');
            $table->string('gender', 10)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('marital_status', 10)->nullable();
            $table->char('phone', 10)->nullable()->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('governorate_id');
            $table->string('address', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('national_id', 'uq_external_persons_national_id');
            $table->fullText('search_name', 'ft_external_persons_search_name');
            $table->index('governorate_id', 'idx_external_persons_governorate');
            $table->index('created_by', 'idx_external_persons_created_by');
            $table->index('updated_by', 'idx_external_persons_updated_by');

            $table->foreign('governorate_id', 'fk_external_persons_governorate')->references('id')->on('governorates')->restrictOnDelete();
            $table->foreign('created_by', 'fk_external_persons_created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by', 'fk_external_persons_updated_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_persons');
    }
};
