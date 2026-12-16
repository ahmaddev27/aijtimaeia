<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The other spellings of a person's name found in the imported files (#385). `other_names` keeps them as written, for
 * the screens; `other_search_names` keeps them through ArabicNormalizer::forSearch, space separated, for the search.
 * Both are nullable with no default (a person with no other spelling holds NULL), so adding them is an instant,
 * metadata-only change and the code that is still running keeps working.
 *
 * The name search stays ONE `MATCH ... AGAINST`: the single-column FULLTEXT is swapped for one over both search columns
 * in a single ALTER, so the table is never without a name index. Building a FULLTEXT index blocks writes to `persons`
 * for the few seconds it takes on about 100,000 rows; the old code's `MATCH(search_name)` stops working once the
 * swap is done, so run this migration right after the new code is deployed (docs/DEPLOYMENT.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table): void {
            $table->json('other_names')->nullable();
            $table->text('other_search_names')->nullable()->collation('utf8mb4_0900_ai_ci');
        });

        DB::statement('ALTER TABLE persons DROP INDEX ft_persons_search_name, ADD FULLTEXT INDEX ft_persons_names (search_name, other_search_names)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE persons DROP INDEX ft_persons_names, ADD FULLTEXT INDEX ft_persons_search_name (search_name)');

        Schema::table('persons', function (Blueprint $table): void {
            $table->dropColumn(['other_names', 'other_search_names']);
        });
    }
};
