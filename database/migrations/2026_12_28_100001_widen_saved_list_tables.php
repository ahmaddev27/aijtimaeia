<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The columns of a file that looks like the structure file. Additive and run before the new code is switched on: the old
 * code still writes `saved_lists.kind`, the new one never does, so it only has to allow null until it is dropped.
 */
return new class extends Migration
{
    /** Behind a long query the lock would wait and hold up everybody behind it, so it gives up after a few seconds. */
    public function up(): void
    {
        $this->guarded(function (): void {
            Schema::table('saved_lists', fn (Blueprint $table) => $this->kind($table)->nullable()->change());
            Schema::table('saved_list_rows', function (Blueprint $table): void {
                $table->string('phone_secondary_text', 60)->nullable()->after('phone_text');
                $table->string('sector_text', 100)->nullable()->after('governorate_text');
                $table->string('region_text', 100)->nullable()->after('sector_text');
                $table->string('gender_text', 20)->nullable()->after('region_text');
                $table->json('diff_fields')->nullable()->after('cut_fields');
            });
        });
    }

    /** `kind` stays nullable: rows written without it could not take the old constraint back. */
    public function down(): void
    {
        $this->guarded(function (): void {
            Schema::table('saved_list_rows', fn (Blueprint $table) => $table->dropColumn([
                'phone_secondary_text', 'sector_text', 'region_text', 'gender_text', 'diff_fields',
            ]));
        });
    }

    private function kind(Blueprint $table): ColumnDefinition
    {
        return $table->string('kind', 20)->charset('ascii')->collation('ascii_bin');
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
