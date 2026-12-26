<?php

namespace Tests\Support;

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

/**
 * Users, studies, letters and requests for the tests of editing a disbursed study. A test that reads the edit page
 * installs FakeViteManifest first.
 */
final class EditStudyKit
{
    /** What editing the study and its money needs. */
    public const MONEY = ['case_studies.update', 'case_studies.view', 'disbursements.approve', 'disbursements.revert'];

    /** @param  list<string>  $permissions */
    public static function editor(array $permissions = self::MONEY): User
    {
        return CaseStudyFormInput::user($permissions);
    }

    /** One user for a whole story: edits the money, disburses, reverts and makes letters. */
    public static function clerk(): User
    {
        return self::editor([...self::MONEY, 'disbursements.view', 'correspondences.view', 'correspondences.create']);
    }

    /** A moment of the business zone as the UTC instant that is stored, whatever the zone is. */
    public static function local(string $at): CarbonImmutable
    {
        return CarbonImmutable::parse($at, BusinessTime::zone())->utc();
    }

    /** The stored form of `local()`. */
    public static function stored(string $at): string
    {
        return self::local($at)->toDateTimeString();
    }

    /**
     * A disbursed study that already has a sender, so that a save with `data()` changes nothing of the study itself.
     *
     * @param  string  $at  the business moment of the payment
     * @param  array<string, mixed>  $state
     */
    public static function paid(string $at, string $amount = '100.00', Currency $currency = Currency::Ils, ?Governorate $governorate = null, array $state = []): CaseStudy
    {
        return CorrespondenceHelpers::study($governorate, $amount, $currency, [
            'disbursed_at' => self::local($at),
            'sender_type' => 'other',
            'sender_name' => 'جهة تجريبية',
            ...$state,
        ]);
    }

    /**
     * The study and sender fields as the form posts them; with no overrides they repeat what `paid()` stored.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function data(array $overrides = []): array
    {
        return $overrides + [
            'sender_type' => 'other',
            'sender_name' => 'جهة تجريبية',
            'family_size' => '5',
            'housing_type' => 'owned',
            'case_description' => 'وصف الحالة',
        ];
    }

    /** @return array<string, mixed>|null the `disbursement` prop of the edit page */
    public static function block(User $user, CaseStudy $study): ?array
    {
        $response = test()->actingAs($user)->get(route('case-studies.edit', $study->id))->assertOk();

        return $response->viewData('page')['props']['disbursement'];
    }

    /**
     * The six money fields as the page sends them: the values it got, the digest, and the changes.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public static function money(User $user, CaseStudy $study, array $changes = []): array
    {
        $block = self::block($user, $study);

        return $changes + [
            'amount' => $block['amount'],
            'currency' => $block['currency'],
            'budget_fund_id' => $block['budget_fund_id'],
            'budget_governorate_id' => $block['budget_governorate_id'],
            'disbursed_on' => $block['disbursed_on'],
            'disbursement_seen' => $block['seen'],
        ];
    }

    /**
     * @param  array<string, mixed>  $money
     * @param  array<string, mixed>  $data
     */
    public static function save(User $user, CaseStudy $study, array $money = [], array $data = []): TestResponse
    {
        return test()->actingAs($user)->put(route('case-studies.update', $study->id), self::data($data) + $money);
    }

    /**
     * @param  array<string, mixed>  $money
     * @param  array<string, mixed>  $data
     */
    public static function saveJson(User $user, CaseStudy $study, array $money = [], array $data = []): TestResponse
    {
        return test()->actingAs($user)->putJson(route('case-studies.update', $study->id), self::data($data) + $money);
    }

    /** The letter of one study (individual) or of several (group), made through the screen's route. */
    public static function letter(User $clerk, CaseStudy ...$studies): Correspondence
    {
        CorrespondenceHelpers::recipient();
        test()->actingAs($clerk)->post(route('correspondences.store'), [
            'kind' => count($studies) > 1 ? 'group' : 'individual',
            'study_ids' => array_map(fn (CaseStudy $study): int => (int) $study->id, $studies),
        ])->assertSessionHasNoErrors();

        return Correspondence::query()->latest('id')->firstOrFail();
    }

    public static function number(Correspondence $letter): string
    {
        return $letter->outgoing_number.'/'.$letter->outgoing_year;
    }

    /** The study's own row on a letter. */
    public static function line(Correspondence $letter, CaseStudy $study): object
    {
        return DB::table('correspondence_case_studies')
            ->where('correspondence_id', $letter->id)->where('case_study_id', $study->id)->first();
    }

    /** @return array<string, mixed> the letter as it is stored, to prove that nothing of it moved */
    public static function row(Correspondence $letter): array
    {
        return (array) DB::table('correspondences')->where('id', $letter->id)->first();
    }

    public static function paidAt(CaseStudy $study): ?string
    {
        return $study->fresh()->getAttribute('disbursed_at')?->toDateTimeString();
    }

    /** Reverts the disbursement and pays the study again, through the approval routes. */
    public static function payAgain(User $clerk, CaseStudy $study, string $amount, string $currency = 'ILS'): void
    {
        test()->actingAs($clerk)->post(route('disbursements.revert', $study->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();
        test()->post(route('disbursements.approve', $study->id), ['amount' => $amount, 'currency' => $currency])->assertSessionHasNoErrors();
    }

    /** The newest «updated» audit entry of a log. */
    public static function updatedEntry(string $log): ?Activity
    {
        return Activity::query()->where('log_name', $log)->where('event', 'updated')->latest('id')->first();
    }

    public static function updatedCount(string $log): int
    {
        return Activity::query()->where('log_name', $log)->where('event', 'updated')->count();
    }
}
