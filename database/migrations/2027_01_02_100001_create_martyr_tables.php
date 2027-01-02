<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The martyr records, their spouses and children, and the one update a family may send from the public link:
 * `martyr_updates.martyr_id` is unique, so the database keeps it at one. Additive; the structure is not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('martyrs', function (Blueprint $table): void {
            $table->id();
            $this->addPersonalColumns($table);
            $this->addOrganisationColumns($table);
            $this->addAgentColumns($table);
            $this->addResidenceColumns($table);
            $table->string('import_note', 500)->nullable();
            $table->string('link_status', 20)->default('open');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $this->addIndexes($table);
            $this->addForeignKeys($table);
        });

        $this->createRelatives();
        $this->createUpdates();
    }

    public function down(): void
    {
        Schema::dropIfExists('martyr_updates');
        Schema::dropIfExists('martyr_relatives');
        Schema::dropIfExists('martyrs');
    }

    private function addPersonalColumns(Blueprint $table): void
    {
        $table->string('national_id', 20)->nullable();
        $table->string('full_name', 150);
        $table->string('search_name', 150);
        $table->date('birth_date')->nullable();
        $table->date('martyrdom_date')->nullable();
        $table->string('gender', 10)->nullable();
        $table->string('marital_status', 20)->nullable();
        $table->boolean('is_employed')->nullable();
        $table->string('employer', 150)->nullable();
        $table->string('job_title', 150)->nullable();
        $table->decimal('salary', 12, 2)->nullable();
        $table->string('salary_currency', 3)->nullable();
    }

    private function addOrganisationColumns(Blueprint $table): void
    {
        $table->unsignedSmallInteger('governorate_id')->nullable();
        $table->string('rank', 30)->nullable();
        $table->string('rank_other', 150)->nullable();
        $table->string('org_area', 150)->nullable();
    }

    private function addAgentColumns(Blueprint $table): void
    {
        $table->string('agent_name', 150)->nullable();
        $table->string('agent_relation', 60)->nullable();
        $table->string('agent_national_id', 20)->nullable();
        $table->string('agent_phone', 20)->nullable();
        $table->string('agent_phone_alt', 20)->nullable();
    }

    private function addResidenceColumns(Blueprint $table): void
    {
        $table->string('housing_status', 20)->nullable();
        $table->string('address')->nullable();
        $table->unsignedSmallInteger('before_governorate_id')->nullable();
        $table->string('before_area', 150)->nullable();
        $table->unsignedSmallInteger('family_governorate_id')->nullable();
        $table->string('family_area', 150)->nullable();
        $table->string('info_source', 30)->nullable();
    }

    private function addIndexes(Blueprint $table): void
    {
        $table->unique('national_id', 'uq_martyrs_national_id');
        $table->index('search_name', 'idx_martyrs_search_name');
        $table->index('agent_phone', 'idx_martyrs_agent_phone');
        // The list of one status or one governorate, newest record first.
        $table->index(['link_status', 'id'], 'idx_martyrs_status_id');
        $table->index(['governorate_id', 'id'], 'idx_martyrs_governorate_id');
        // The «is this governorate in use» check reads the other two columns too.
        $table->index('before_governorate_id', 'idx_martyrs_before_governorate');
        $table->index('family_governorate_id', 'idx_martyrs_family_governorate');
    }

    private function addForeignKeys(Blueprint $table): void
    {
        foreach (['governorate_id', 'before_governorate_id', 'family_governorate_id'] as $column) {
            $table->foreign($column, "fk_martyrs_{$column}")->references('id')->on('governorates')->restrictOnDelete();
        }
        foreach (['created_by', 'updated_by'] as $column) {
            $table->foreign($column, "fk_martyrs_{$column}")->references('id')->on('users')->nullOnDelete();
        }
    }

    private function createRelatives(): void
    {
        Schema::create('martyr_relatives', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('martyr_id');
            $table->string('kind', 10);
            $table->unsignedSmallInteger('position');
            $table->string('full_name', 150);
            $table->string('national_id', 20)->nullable();
            $table->string('gender', 10)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('health_status', 20)->nullable();
            $table->boolean('is_alive')->nullable();

            $table->index(['martyr_id', 'kind', 'position'], 'idx_martyr_relatives_martyr');
            $table->foreign('martyr_id', 'fk_martyr_relatives_martyr')->references('id')->on('martyrs')->cascadeOnDelete();
        });
    }

    private function createUpdates(): void
    {
        Schema::create('martyr_updates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('martyr_id');
            $table->string('status', 20)->default('pending');
            $table->json('data');
            $table->string('review_note', 500)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique('martyr_id', 'uq_martyr_updates_martyr');
            $table->index(['status', 'id'], 'idx_martyr_updates_status_id');
            $table->foreign('martyr_id', 'fk_martyr_updates_martyr')->references('id')->on('martyrs')->restrictOnDelete();
            $table->foreign('reviewed_by', 'fk_martyr_updates_reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }
};
