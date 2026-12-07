<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether the public member-request link accepts requests for a governorate. Closed until someone opens it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('governorates', function (Blueprint $table): void {
            $table->boolean('intake_open')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('governorates', function (Blueprint $table): void {
            $table->dropColumn('intake_open');
        });
    }
};
