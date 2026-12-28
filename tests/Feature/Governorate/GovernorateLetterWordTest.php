<?php

use App\Enums\MemberRequestStatus;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use App\Services\Governorate\GovernorateLetterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;
use Tests\Support\WordFile;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

function sentWordLetter(User $account): GovernorateLetter
{
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'status' => MemberRequestStatus::Approved]);

    return app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));
}

it('downloads the Word file with no-store and audits it', function () {
    $account = Kit::account();
    $letter = sentWordLetter($account);

    $response = $this->actingAs($account)->get(route('governorate.letters.word', $letter->id))->assertOk()
        ->assertDownload($letter->letter_number.'-'.$letter->letter_year.'.docx');
    $texts = implode("\n", WordFile::texts(WordFile::parts($response->streamedContent())['word/document.xml']));

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.wordprocessingml.document')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($texts)->toContain('الموضوع: مساعدة مالية')->toContain('نأمل منكم صرف مبلغ 150 شيكل لعدد 1')
        ->and(Activity::query()->where('log_name', 'export')->sole()->properties['format'])->toBe('docx');
});

it('keeps the number of the letter whatever is downloaded', function () {
    $account = Kit::account();
    $letter = sentWordLetter($account);
    $sequences = DB::table('document_sequences')->get()->toArray();

    foreach (['pdf', 'word', 'word'] as $format) {
        $this->actingAs($account)->get(route('governorate.letters.'.$format, $letter->id))->assertOk()->streamedContent();
    }

    expect(DB::table('document_sequences')->get()->toArray())->toEqual($sequences)
        ->and(GovernorateLetter::query()->sole()->letter_number)->toBe($letter->letter_number);
});

it('answers 404 for the Word file of another governorate', function () {
    $letter = GovernorateLetter::factory()->create();

    $this->actingAs(Kit::account())->get(route('governorate.letters.word', $letter->id))->assertNotFound();
    expect(Activity::query()->where('log_name', 'export')->count())->toBe(0);
});

it('sends a guest to sign in', function () {
    $letter = GovernorateLetter::factory()->create();

    $this->get(route('governorate.letters.word', $letter->id))->assertRedirect(route('login'));
    $this->get(route('incoming-letters.word', $letter->id))->assertRedirect(route('login'));
});

it('lets the committee download the Word file only with the print permission', function () {
    $letter = sentWordLetter(Kit::account());

    $this->actingAs(Kit::manager(['governorate_letters.view', 'governorate_letters.print']))
        ->get(route('incoming-letters.word', $letter->id))->assertOk();
    $this->actingAs(Kit::manager(['governorate_letters.view']))
        ->get(route('incoming-letters.word', $letter->id))->assertForbidden();
});
