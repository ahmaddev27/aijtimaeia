<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('person_id');
            $table->string('source', 12);
            $table->string('title', 190)->default('');
            $table->string('title_normalized', 190)->collation('utf8mb4_bin')->default('');
            $table->unsignedInteger('org_task_id')->nullable();
            $table->unsignedSmallInteger('committee_id')->nullable();
            // Lets the UNIQUE index treat "no committee" as a value, since NULLs never collide. VIRTUAL, not STORED: MySQL rejects ON DELETE SET NULL on the base column of a stored generated column.
            $table->unsignedSmallInteger('committee_key')->virtualAs('IFNULL(`committee_id`, 0)');
            $table->timestamps();

            $table->unique(['person_id', 'source', 'title_normalized', 'committee_key'], 'uq_person_roles_unique');
            $table->index('committee_id', 'idx_person_roles_committee');
            $table->index('org_task_id', 'idx_person_roles_org_task');
            $table->foreign('person_id', 'fk_person_roles_person')->references('id')->on('persons')->cascadeOnDelete();
            $table->foreign('committee_id', 'fk_person_roles_committee')->references('id')->on('committees')->nullOnDelete();
            $table->foreign('org_task_id', 'fk_person_roles_org_task')->references('id')->on('org_tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_roles');
    }
};
