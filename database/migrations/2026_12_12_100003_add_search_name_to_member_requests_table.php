<?php

use App\Support\ArabicNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the governorate portal's list needs (#254): the name search the whole system uses (`search_name`, FULLTEXT) and an
 * index for the list of one governorate by date when no status is chosen. Additive; existing rows are filled in chunks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_requests', function (Blueprint $table): void {
            $table->string('search_name', 190)->default('')->after('full_name');
            $table->index(['governorate_id', 'created_at'], 'idx_member_requests_gov_created');
        });

        $this->fillSearchNames();

        Schema::table('member_requests', function (Blueprint $table): void {
            $table->fullText('search_name', 'ft_member_requests_search_name');
        });
    }

    public function down(): void
    {
        Schema::table('member_requests', function (Blueprint $table): void {
            $table->dropFullText('ft_member_requests_search_name');
            $table->dropIndex('idx_member_requests_gov_created');
            $table->dropColumn('search_name');
        });
    }

    private function fillSearchNames(): void
    {
        DB::table('member_requests')->select(['id', 'full_name'])->orderBy('id')->chunkById(1000, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('member_requests')->where('id', $row->id)->update(['search_name' => ArabicNormalizer::forSearch((string) $row->full_name)]);
            }
        });
    }
};
