<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table) {
            $table->id();
            $table->string('national_id', 12)->nullable()->charset('ascii')->collation('ascii_bin');
            $table->string('national_id_raw', 40)->nullable();
            $table->string('id_status', 20)->default('missing');
            $table->string('full_name', 190);
            $table->string('search_name', 255)->collation('utf8mb4_0900_ai_ci');
            $table->string('gender', 10)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('marital_status', 10)->nullable();
            $table->string('address', 255)->nullable();
            $table->char('phone_primary', 10)->nullable()->charset('ascii')->collation('ascii_bin');
            $table->char('phone_secondary', 10)->nullable()->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('governorate_id')->nullable();
            $table->unsignedSmallInteger('sector_id')->nullable();
            $table->unsignedInteger('region_id')->nullable();
            $table->unsignedInteger('org_task_id')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_leadership')->default(false);
            $table->boolean('in_allowance_list')->default(false);
            $table->string('source', 10)->default('import');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $this->addIndexes($table);
            $this->addForeignKeys($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }

    private function addIndexes(Blueprint $table): void
    {
        $table->unique('national_id', 'uq_persons_national_id');
        $table->fullText('search_name', 'ft_persons_search_name');
        $table->index(['governorate_id', 'sector_id', 'region_id'], 'idx_persons_structure');
        $table->index('sector_id', 'idx_persons_sector');
        $table->index('region_id', 'idx_persons_region');
        $table->index('org_task_id', 'idx_persons_org_task');
        $table->index('phone_primary', 'idx_persons_phone_primary');
        $table->index('phone_secondary', 'idx_persons_phone_secondary');
        $table->index('is_leadership', 'idx_persons_is_leadership');
        $table->index('in_allowance_list', 'idx_persons_in_allowance');
        $table->index('id_status', 'idx_persons_id_status');
        $table->index('full_name', 'idx_persons_full_name');
        $table->index('created_by', 'idx_persons_created_by');
        $table->index('updated_by', 'idx_persons_updated_by');
    }

    private function addForeignKeys(Blueprint $table): void
    {
        $table->foreign('governorate_id', 'fk_persons_governorate')->references('id')->on('governorates')->nullOnDelete();
        $table->foreign('sector_id', 'fk_persons_sector')->references('id')->on('sectors')->nullOnDelete();
        $table->foreign('region_id', 'fk_persons_region')->references('id')->on('regions')->nullOnDelete();
        $table->foreign('org_task_id', 'fk_persons_org_task')->references('id')->on('org_tasks')->nullOnDelete();
        $table->foreign('created_by', 'fk_persons_created_by')->references('id')->on('users')->nullOnDelete();
        $table->foreign('updated_by', 'fk_persons_updated_by')->references('id')->on('users')->nullOnDelete();
    }
};
