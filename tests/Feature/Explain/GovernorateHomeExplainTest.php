<?php

use App\Models\CaseStudy;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The grouped query behind the «عند اللجنة» numbers of the governorate home page (#281). Its requests and letters
// queries are tested with the other queries of those tables (GovernorateAccountExplainTest, GovernorateLetterExplainTest).
beforeEach(function () {
    ExplainDataset::seeded();
    $this->governorateId = (int) DB::table('governorates')->orderBy('id')->value('id');
    DB::table('case_studies')->whereRaw('id % 20 = 0')->update(['sender_governorate_id' => $this->governorateId]);
    DB::statement('ANALYZE TABLE case_studies');
    // Every twentieth study belongs to it, so a month of it spans about a thousand studies of all senders: only the sender index is selective.
    // A window of about fifty of its studies, taken from the data itself.
    $dates = DB::table('case_studies')->where('sender_governorate_id', $this->governorateId)->orderBy('created_at')->offset(100)->limit(50)->pluck('created_at');
    $this->from = $dates->first();
    $this->to = $dates->last();
});

afterAll(fn () => ExplainDataset::purge());

it('counts the studies a governorate sent in a month through the sender, creation date and status index', function () {
    $query = CaseStudy::query()->where('sender_governorate_id', $this->governorateId)
        ->where('created_at', '>=', $this->from)
        ->where('created_at', '<', $this->to)
        ->toBase()->groupBy('status', 'currency')->selectRaw('status, currency, COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount');

    $this->assertNoFullScan($query);
    $this->assertAccessPath($query, 'case_studies', 'idx_case_studies_sender_governorate_created', ['range']);
});
