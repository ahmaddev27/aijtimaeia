<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A list has a name and no kind. Run after the new code is switched on: the old code reads the column. */
return new class extends Migration
{
    public function up(): void
    {
        $this->guarded(fn () => Schema::table('saved_lists', fn (Blueprint $table) => $table->dropColumn('kind')));
    }

    public function down(): void
    {
        $this->guarded(fn () => Schema::table('saved_lists', function (Blueprint $table): void {
            $table->string('kind', 20)->charset('ascii')->collation('ascii_bin')->nullable()->after('name_key');
        }));
    }

    private function guarded(Closure $change): void
    {
        DB::statement('SET SESSION lock_wait_timeout = 5');

        try {
            $change();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = DEFAULT');
        }
    }
};
