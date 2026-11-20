<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lookup_aliases', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type', 20);
            // Not a foreign key: the parent table depends on the type.
            $table->unsignedInteger('scope_id')->default(0);
            $table->string('alias', 190);
            $table->string('alias_normalized', 190)->collation('utf8mb4_bin');
            $table->unsignedInteger('target_id');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['type', 'scope_id', 'alias_normalized'], 'uq_lookup_aliases_scope');
            $table->index(['type', 'target_id'], 'idx_lookup_aliases_target');
            $table->index('created_by', 'idx_lookup_aliases_created_by');
            $table->foreign('created_by', 'fk_lookup_aliases_created_by')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lookup_aliases');
    }
};
