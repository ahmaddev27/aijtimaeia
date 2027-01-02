<?php

namespace Database\Seeders;

use App\Enums\AccountType;
use App\Enums\BudgetEntryKind;
use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Enums\Gender;
use App\Enums\IntakeTicketStatus;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestStatus;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\Committee;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Models\GovernorateLetter;
use App\Models\IntakeTicket;
use App\Models\IntakeTicketBatch;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\SourceRecord;
use App\Models\User;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\Correspondences\NewCorrespondence;
use App\Services\Intake\TicketCodeCodec;
use App\Services\Persons\PersonOtherNamesService;
use App\Services\SettingsService;
use App\Support\ArabicNormalizer;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Support\FakePhone;

/**
 * Fake accounts and a small fake data set for the browser end-to-end suite (.github/workflows/e2e.yml) only.
 * Run explicitly: php artisan db:seed --class=E2eSeeder. It is not part of DatabaseSeeder and refuses to run unless
 * the database name ends in `_testing`. The ids and phones it creates are written to a gitignored state file
 * (tests/e2e/.state/data.json) that the specs read, so no id or phone literal exists in the code.
 */
class E2eSeeder extends Seeder
{
    public const STATE_FILE = 'tests/e2e/.state/data.json';

    /** Far above what the UI hands out, so a study created in a spec never collides with a seeded number. */
    private const NUMBER_BASE = 9000;

    /** How another imported file spells the name of the seeded person «أسماء ليلى التجريبية». */
    private const OTHER_SPELLING = 'اسماء ليلى المسجلة بالكشف';

    private const PERSON_ROLE_NAMES = [
        'viewer' => 'e2e_persons_viewer',
        'clerk' => 'e2e_governorate_clerk',
        'studies' => 'e2e_case_studies_viewer',
    ];

    /** @var array<string, mixed> */
    private array $state = [];

    public function run(): void
    {
        $this->guardDatabase();
        $password = $this->password();

        $this->call(RolesAndPermissionsSeeder::class);
        $governorates = $this->seedGovernorates();
        $this->seedCommittees();
        $this->seedUsers($password, $governorates);
        $persons = $this->seedPersons($governorates);
        $admin = User::query()->where('username', 'e2e.super')->firstOrFail();
        $this->seedCaseStudies($persons, $admin);
        $this->seedExternalCases($governorates, $admin);
        $this->seedIntake($governorates);
        $this->seedLetterRecipient();
        $this->seedPaidEditStudy($persons['paid_edit'], $admin);
        $this->seedMemberRequests($governorates);
        $this->seedBudgets($governorates['a'], $admin);
        $this->seedImportDiffPeople($governorates['a']);
        $this->seedTicketHistory($governorates['a'], $admin);
        $this->seedFieldCorrespondence($governorates, $admin);
        $this->seedGovernorateHome($governorates['a'], $admin);
        $this->seedSheetCheck($governorates['a'], $admin);
        $this->seedSavedLists($governorates['a']);
        $this->seedStructureCheck($governorates['a']);
        $this->writeState();
    }

    /** A correspondence is refused while the recipient is unset, so the fake one the browser specs print to is set here. */
    private function seedLetterRecipient(): void
    {
        app(SettingsService::class)->update([
            SettingsService::RECIPIENT_NAME => 'مستلم تجريبي',
            SettingsService::RECIPIENT_TITLE => 'منصب تجريبي',
        ], null);
    }

    /**
     * The study the edit spec corrects after its disbursement, with its own individual letter. It is in dollars, which
     * the monthly budget report in shekels never counts.
     */
    private function seedPaidEditStudy(Person $person, User $admin): void
    {
        $study = $this->study($person, 95, 'disbursed', $admin, [
            'sender_type' => 'other', 'sender_name' => 'جهة التعديل التجريبية',
        ]);
        $study->forceFill(['amount' => 120, 'currency' => Currency::Usd])->save();

        $letter = app(CorrespondenceService::class)->create(
            new NewCorrespondence(CorrespondenceKind::Individual, [$study->id]),
            $admin,
        );

        $this->state['case_studies']['paid_edit'] = ['id' => $study->id, 'number' => $study->outgoing_number];
        $this->state['paid_edit_letter'] = ['number' => $letter->outgoing_number.'/'.$letter->outgoing_year];
    }

    private function guardDatabase(): void
    {
        $name = (string) DB::connection()->getDatabaseName();

        if (! str_ends_with($name, '_testing')) {
            throw new RuntimeException('بذر اختبارات المتصفح يعمل على قاعدة بيانات اسمها ينتهي بـ _testing فقط.');
        }
    }

    private function password(): string
    {
        $password = (string) getenv('E2E_PASSWORD');

        if (strlen($password) < 16) {
            throw new RuntimeException('عيّن E2E_PASSWORD (16 حرفاً على الأقل) قبل تشغيل البذر.');
        }

        return $password;
    }

    /** @return array{a: Governorate, b: Governorate} */
    private function seedGovernorates(): array
    {
        $a = Governorate::factory()->create(['name' => 'محافظة الاختبار أ', 'name_normalized' => 'محافظه الاختبار ا']);
        $b = Governorate::factory()->create(['name' => 'محافظة الاختبار ب', 'name_normalized' => 'محافظه الاختبار ب']);
        $this->state['governorates'] = ['a' => $a->name, 'b' => $b->name];

        return ['a' => $a, 'b' => $b];
    }

    /** @param  array{a: Governorate, b: Governorate}  $governorates */
    private function seedUsers(string $password, array $governorates): void
    {
        $this->createRoles();
        $make = fn (string $username, string $name, string $role, ?Governorate $governorate = null, AccountType $type = AccountType::Staff) => $this->createUser($username, $name, $password, $role, $governorate, $type);

        $make('e2e.super', 'مدير النظام الأعلى (تجريبي)', RoleName::SuperAdmin->value);
        $make('e2e.manager', 'مدير نظام (تجريبي)', RoleName::SystemManager->value);
        $make('e2e.researcher', 'باحث اجتماعي (تجريبي)', RoleName::SocialResearcher->value);
        $make('e2e.approver', 'معتمد صرف (تجريبي)', RoleName::DisbursementApprover->value);
        $make('e2e.reports', 'مشاهد تقارير (تجريبي)', RoleName::ReportsViewer->value);
        $make('e2e.viewer', 'مستعلم فقط (تجريبي)', self::PERSON_ROLE_NAMES['viewer']);
        $make('e2e.studies', 'مشاهد دراسات (تجريبي)', self::PERSON_ROLE_NAMES['studies']);
        $make('e2e.logout', 'حساب خروج (تجريبي)', self::PERSON_ROLE_NAMES['viewer']);
        $make('e2e.gov_a', 'موظف المحافظة أ (تجريبي)', self::PERSON_ROLE_NAMES['clerk'], $governorates['a']);
        // The one real governorate account (portal only): its role holds exactly the role's default permissions.
        $make('e2e.staff', 'حساب المحافظة أ (تجريبي)', RoleName::GovernorateStaff->value, $governorates['a'], AccountType::Governorate);
        $make('e2e.gov_b', 'موظف المحافظة ب (تجريبي)', self::PERSON_ROLE_NAMES['clerk'], $governorates['b']);
    }

    private function createRoles(): void
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');
        Role::findOrCreate(RoleName::GovernorateStaff->value, 'web')->syncPermissions(RoleName::GovernorateStaff->defaultPermissions());
        Role::findOrCreate(self::PERSON_ROLE_NAMES['viewer'], 'web')->syncPermissions([Permission::PersonsView->value]);
        // Sees case studies but can neither create nor disburse: no seeded role does (#348).
        Role::findOrCreate(self::PERSON_ROLE_NAMES['studies'], 'web')->syncPermissions([Permission::CaseStudiesView->value]);
        // Deliberately without external_cases.all_governorates: the scope is the user's own governorate.
        Role::findOrCreate(self::PERSON_ROLE_NAMES['clerk'], 'web')->syncPermissions([
            Permission::ExternalCasesView->value, Permission::ExternalCasesCreate->value,
            Permission::ExternalCasesUpdate->value, Permission::ExternalCasesPrint->value,
            Permission::ExternalCasesBatch->value, Permission::ExternalCasesExport->value,
        ]);
    }

    private function createUser(string $username, string $name, string $password, string $role, ?Governorate $governorate, AccountType $type = AccountType::Staff): void
    {
        $user = User::query()->create([
            'name' => $name,
            'username' => $username,
            'password' => $password,
            'is_active' => true,
            'must_change_password' => false,
            'governorate_id' => $governorate?->id,
            'account_type' => $type,
        ]);
        $user->assignRole($role);
    }

    /**
     * @param  array{a: Governorate, b: Governorate}  $governorates
     * @return array<string, Person>
     */
    private function seedPersons(array $governorates): array
    {
        $named = [
            'hamza' => ['إبراهيم سامر النموذجي', $governorates['a']],
            'second' => ['أسماء ليلى التجريبية', $governorates['a']],
            'edit' => ['محمد عمر الاختباري', $governorates['a']],
            'create' => ['سلمى نور المثالية', $governorates['b']],
            'duplicate' => ['هدى رامي الوهمي', $governorates['b']],
            'disburse' => ['خالد يوسف الفرضي', $governorates['b']],
            'reject' => ['ريم باسل الافتراضي', $governorates['b']],
            'revert' => ['عمر زياد التقديري', $governorates['b']],
            'reject_dup' => ['ليث كمال الرمزي', $governorates['b']],
            'corr_one' => ['نادر سليم الخيالي', $governorates['a']],
            'corr_two' => ['دعاء فؤاد المفترضة', $governorates['a']],
            'corr_three' => ['رنا ماجد الافتراضية', $governorates['a']],
            'repeat' => ['منير حاتم المكرَّر', $governorates['a']],
            'repeat_form' => ['سهى جابر الناقصة', $governorates['a']],
            'list_delete' => ['فادي هشام العابر', $governorates['a']],
            'paid_delete' => ['وسيم عادل المنصرف', $governorates['a']],
            'paid_edit' => ['باسم هاني المصحَّح', $governorates['a']],
            'replace_old' => ['طارق منذر المستبدَل', $governorates['a']],
            'replace_new' => ['غسان رائد البديل', $governorates['a']],
            'abu' => ['جميل نبيل ابو ظريف', $governorates['a']],
        ];
        $persons = [];

        foreach ($named as $key => [$name, $governorate]) {
            $persons[$key] = $this->createPerson($name, $governorate);
        }

        Person::factory()->count(15)->create(['gender' => Gender::Male, 'marital_status' => MaritalStatus::Married]);
        $this->seedOtherSpelling($persons['second']);
        $this->state['persons'] = array_map(fn (Person $person): array => [
            'id' => $person->id, 'name' => $person->full_name, 'national_id' => $person->national_id, 'phone' => $person->phone_primary,
        ], $persons);

        return $persons;
    }

    /** A second file spells this person's name differently (#385); the name search must find that spelling too. */
    private function seedOtherSpelling(Person $person): void
    {
        SourceRecord::factory()->create(['person_id' => $person->id, 'raw_data' => ['الاسم' => self::OTHER_SPELLING]]);
        app(PersonOtherNamesService::class)->refresh([$person->id]);
    }

    private function createPerson(string $name, Governorate $governorate): Person
    {
        return Person::factory()->create([
            'full_name' => $name,
            'search_name' => ArabicNormalizer::forSearch($name),
            'gender' => Gender::Male,
            'marital_status' => MaritalStatus::Married,
            'governorate_id' => $governorate->id,
        ]);
    }

    /** @param  array<string, Person>  $persons */
    private function seedCaseStudies(array $persons, User $admin): void
    {
        $studies = [
            'disburse' => $this->study($persons['disburse'], 1),
            'reject' => $this->study($persons['reject'], 2),
            'duplicate' => $this->study($persons['duplicate'], 3),
            'reject_dup' => $this->study($persons['reject_dup'], 4, 'rejected', $admin),
            'revert' => $this->study($persons['revert'], 5, 'disbursed', $admin),
            'corr_one' => $this->study($persons['corr_one'], 6, 'disbursed', $admin),
            'corr_two' => $this->study($persons['corr_two'], 7, 'disbursed', $admin),
            // The group letter of the picker takes these two only: a study with a letter leaves the picker (one letter per study).
            'corr_three' => $this->study($persons['corr_three'], 93, 'disbursed', $admin),
            // «صرف جديد» (#337): one study with every field the form requires, one without a sending party.
            'repeat' => $this->study($persons['repeat'], 90, 'disbursed', $admin, [
                'task_title' => 'مهمة التكرار', 'sender_type' => 'other', 'sender_name' => 'جهة التكرار التجريبية',
            ]),
            'repeat_form' => $this->study($persons['repeat_form'], 91, 'disbursed', $admin),
            // A pending study the list's delete icon removes (#363).
            'list_delete' => $this->study($persons['list_delete'], 92),
            // A disbursed study whose delete asks for a reason and gives its amount back to the budget.
            'paid_delete' => $this->study($persons['paid_delete'], 94, 'disbursed', $admin),
            // A pending study that goes to another person.
            'replace' => $this->study($persons['replace_old'], 89),
        ];
        // A person is entered once a month, so the study to repeat was paid in an earlier one.
        $studies['repeat']->forceFill(['disbursed_at' => now()->subMonthsNoOverflow(2)])->save();
        $this->state['case_studies'] = array_map(fn (CaseStudy $study): array => [
            'id' => $study->id, 'number' => $study->outgoing_number,
        ], $studies);
    }

    /** @param  array<string, mixed>  $extra  more columns of the study */
    private function study(Person $person, int $offset, string $status = 'pending', ?User $by = null, array $extra = []): CaseStudy
    {
        $factory = CaseStudy::factory()->state([
            'person_id' => $person->id,
            'outgoing_number' => self::NUMBER_BASE + $offset,
            'governorate_id' => $person->governorate_id,
            'person_snapshot' => [
                'full_name' => $person->full_name, 'national_id' => $person->national_id,
                'gender' => 'male', 'marital_status' => 'married', 'phone_primary' => $person->phone_primary,
            ],
            ...$extra,
        ]);

        return match ($status) {
            'disbursed' => $factory->disbursed($by?->id)->create(),
            'rejected' => $factory->rejected($by?->id)->create(),
            default => $factory->create(),
        };
    }

    /** The sending committees the case-study forms offer (issue #246). */
    private function seedCommittees(): void
    {
        $committee = Committee::factory()->create(['name' => 'لجنة الاختبار الأولى', 'name_normalized' => 'لجنه الاختبار الاولى']);
        $this->state['committees'] = ['a' => $committee->name];
    }

    /** @param  array{a: Governorate, b: Governorate}  $governorates */
    private function seedExternalCases(array $governorates, User $admin): void
    {
        $caseA = $this->externalCase($governorates['a'], 1, $admin);
        $caseB = $this->externalCase($governorates['b'], 2, $admin);
        $this->state['external_cases'] = [
            'a' => ['id' => $caseA->id, 'number' => $caseA->outgoing_number],
            'b' => ['id' => $caseB->id, 'number' => $caseB->outgoing_number],
        ];
        $this->seedBatchData($governorates['a'], $admin);
        $this->seedLetterCases($governorates['a'], $admin);
    }

    /**
     * Governorate A cases for the row-icon specs: a disbursed one the spec makes the letter of (dollars, which the monthly
     * budget report in shekels never counts), an approved one in no batch the spec deletes, and a disbursed one the spec deletes with a reason.
     */
    private function seedLetterCases(Governorate $governorate, User $admin): void
    {
        $paid = $this->externalCase($governorate, 31, $admin, [
            'status' => ExternalCaseStatus::Disbursed, 'amount' => 90, 'currency' => Currency::Usd, 'disbursed_at' => now(), 'disbursed_by' => $admin->id,
            'case_description' => 'يعاني من مرض مزمن',
        ]);
        $removable = $this->externalCase($governorate, 32, $admin, ['status' => ExternalCaseStatus::GovernorateApproved]);
        $removablePaid = $this->externalCase($governorate, 33, $admin, [
            'status' => ExternalCaseStatus::Disbursed, 'amount' => 45, 'currency' => Currency::Usd, 'disbursed_at' => now(), 'disbursed_by' => $admin->id,
        ]);

        $this->state['external_cases']['letter_paid'] = ['id' => $paid->id, 'number' => $paid->outgoing_number];
        $this->state['external_cases']['removable'] = ['id' => $removable->id, 'number' => $removable->outgoing_number];
        $this->state['external_cases']['removable_paid'] = ['id' => $removablePaid->id, 'number' => $removablePaid->outgoing_number];
    }

    /**
     * Governorate A cases for the batch and the approval specs: two approved ones waiting for a batch, and a batch of
     * two cases (amount and currency set) the committee disburses and rejects. The batch number is far above what the
     * sequence hands out, so a batch created in a spec never collides with it.
     */
    private function seedBatchData(Governorate $governorate, User $admin): void
    {
        $candidates = [
            'candidate_1' => $this->externalCase($governorate, 3, $admin, ['status' => ExternalCaseStatus::GovernorateApproved, 'amount' => 100, 'currency' => Currency::Usd]),
            'candidate_2' => $this->externalCase($governorate, 4, $admin, ['status' => ExternalCaseStatus::GovernorateApproved, 'amount' => 200, 'currency' => Currency::Ils]),
        ];
        $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id, 'batch_number' => self::NUMBER_BASE, 'created_by' => $admin->id]);
        $batched = ['status' => ExternalCaseStatus::InBatch, 'batch_id' => $batch->id, 'amount' => 150, 'currency' => Currency::Usd];
        $inBatch = ['disburse' => $this->externalCase($governorate, 5, $admin, $batched), 'reject' => $this->externalCase($governorate, 6, $admin, $batched)];

        foreach ([...$candidates, ...$inBatch] as $key => $case) {
            $this->state['external_cases'][$key] = ['id' => $case->id, 'number' => $case->outgoing_number];
        }
        $this->state['external_batch'] = ['id' => $batch->id, 'number' => $batch->batch_number];
    }

    /** @param  array<string, mixed>  $override */
    private function externalCase(Governorate $governorate, int $offset, User $admin, array $override = []): ExternalCase
    {
        $person = ExternalPerson::factory()->create(['governorate_id' => $governorate->id, 'gender' => 'male', 'marital_status' => 'married']);

        return ExternalCase::factory()->create([
            'external_person_id' => $person->id,
            'governorate_id' => $governorate->id,
            'outgoing_number' => self::NUMBER_BASE + $offset,
            'person_snapshot' => ['full_name' => $person->full_name, 'national_id' => $person->national_id, 'gender' => 'male', 'marital_status' => 'married'],
            'created_by' => $admin->id,
        ] + $override);
    }

    /**
     * The public request link: governorate A takes requests, with members of A (one per spec that causes failures, so no id's brake is shared), one of B and three tickets of A whose
     * numbers are random and written to the state file only (the specs read them from there).
     *
     * @param  array{a: Governorate, b: Governorate}  $governorates
     */
    private function seedIntake(array $governorates): void
    {
        $governorates['a']->forceFill(['intake_open' => true])->save();
        $member = $this->createPerson('عضو الطلب العام التجريبي', $governorates['a']);
        $outsider = $this->createPerson('عضو آخر للطلب العام', $governorates['b']);
        $second = $this->createPerson('عضو ثان من المحافظة نفسها', $governorates['a']);
        $bound = $this->createPerson('عضو التذكرة المربوطة', $governorates['a']);
        $wrong = $this->createPerson('عضو المحاولات الخاطئة', $governorates['a']);
        $codec = app(TicketCodeCodec::class);
        $codes = [];

        foreach (['flow', 'wrong_ids', 'bound'] as $name) {
            do {
                $codes[$name] = $codec->generate();
            } while (in_array($codes[$name], array_slice($codes, 0, -1), true));
        }

        foreach ($codes as $code) {
            IntakeTicket::factory()->withCode($code)->create(['governorate_id' => $governorates['a']->id]);
        }

        $this->state['intake'] = [
            'member' => ['national_id' => $member->national_id, 'full_name' => $member->full_name],
            'second' => ['national_id' => $second->national_id],
            'bound' => ['national_id' => $bound->national_id],
            'wrong' => ['national_id' => $wrong->national_id],
            'outsider' => ['national_id' => $outsider->national_id],
            'codes' => $codes,
        ];
    }

    /**
     * Public-link member requests for the governorate portal specs: three of governorate A (the first has a phone) and
     * one of B, which governorate A's account must never see. Each request has its own member and ticket.
     *
     * @param  array{a: Governorate, b: Governorate}  $governorates
     */
    private function seedMemberRequests(array $governorates): void
    {
        $requests = [
            'a1' => ['سامي الأول التجريبي', $governorates['a'], true],
            'a2' => ['منى الثانية التجريبية', $governorates['a'], false],
            'a3' => ['يوسف الثالث التجريبي', $governorates['a'], false],
            'b' => ['دانا الرابعة الاختبارية', $governorates['b'], false],
        ];

        foreach ($requests as $key => [$name, $governorate, $withPhone]) {
            $person = $this->createPerson($name, $governorate);
            $request = MemberRequest::factory()->create([
                'governorate_id' => $governorate->id,
                'person_id' => $person->id,
                'ticket_id' => IntakeTicket::factory()->create(['governorate_id' => $governorate->id])->id,
                'full_name' => $name,
                'phone_primary' => $withPhone ? FakePhone::local() : null,
            ]);
            $this->state['member_requests'][$key] = ['id' => $request->id, 'name' => $name, 'national_id' => $person->national_id];
        }

        $this->seedFreshTicket($governorates['a']);
        $this->seedAddableCase($governorates['a']);
        $this->seedLetterData($governorates);
    }

    /** A registry member of A with no request: the add-case spec looks them up by national id (#263). */
    private function seedAddableCase(Governorate $governorate): void
    {
        $person = $this->createPerson('خالد الخامس التجريبي', $governorate);
        $this->state['addable_case'] = ['name' => $person->full_name, 'national_id' => $person->national_id];
    }

    /** A spare ticket of A: the spec that rejects a request tries it for the same member and must be refused (#265). */
    private function seedFreshTicket(Governorate $governorate): void
    {
        $code = app(TicketCodeCodec::class)->generate();
        IntakeTicket::factory()->withCode($code)->create(['governorate_id' => $governorate->id]);
        $this->state['fresh_ticket_code'] = $code;
    }

    /**
     * Governorate letters (#255): two approved requests of A that no letter carries yet (the letter spec sends them), and
     * a letter of B that the account of A must never reach.
     *
     * @param  array{a: Governorate, b: Governorate}  $governorates
     */
    private function seedLetterData(array $governorates): void
    {
        $approved = ['approved_1' => 'ليلى المقبولة الأولى التجريبية', 'approved_2' => 'عمر المقبول الثاني التجريبي'];

        foreach ($approved as $key => $name) {
            $request = MemberRequest::factory()->create([
                'governorate_id' => $governorates['a']->id,
                'person_id' => $this->createPerson($name, $governorates['a'])->id,
                'ticket_id' => IntakeTicket::factory()->create(['governorate_id' => $governorates['a']->id])->id,
                'full_name' => $name,
                'status' => MemberRequestStatus::Approved,
                'reviewed_at' => now(),
            ]);
            $this->state['member_requests'][$key] = ['id' => $request->id, 'name' => $name];
        }

        $this->seedPagedApprovedRequests($governorates['a']);

        $other = GovernorateLetter::factory()->create(['governorate_id' => $governorates['b']->id, 'governorate_name' => $governorates['b']->name]);
        $this->state['other_letter'] = ['id' => $other->id, 'number' => $other->displayNumber()];
    }

    /**
     * Approved requests of A older than every other one, so the selection list of a new letter needs a second page
     * (25 a page): the oldest sits alone at the end, for the spec that picks a request from page two.
     */
    private function seedPagedApprovedRequests(Governorate $governorate): void
    {
        foreach (range(0, 27) as $i) {
            $name = $i === 0 ? 'حمزة الأخير التجريبي' : 'طلب إضافي مقبول رقم '.$i;
            $request = MemberRequest::factory()->create([
                'governorate_id' => $governorate->id,
                'person_id' => $this->createPerson($name, $governorate)->id,
                'ticket_id' => IntakeTicket::factory()->create(['governorate_id' => $governorate->id])->id,
                'full_name' => $name,
                'status' => MemberRequestStatus::Approved,
                'reviewed_at' => now(),
                'created_at' => now()->subDays(30)->addMinutes($i),
            ]);
            $i === 0 && $this->state['member_requests']['paged_last'] = ['id' => $request->id, 'name' => $name];
        }
    }

    /**
     * The monthly budget report (#276) for the current month, in shekels (the report's default currency): governorate A
     * and the first fund get a monthly amount, A also gets last month's amount (the carry-over) and an extra balance.
     * A humanitarian case of A and a study charged to the fund are disbursed this month; pending records (a study to
     * disburse onto the fund, one for the warning, a humanitarian case) are left for monthly specs. Dates are mid-day
     * on the second of the month, away from the business month boundary.
     */
    private function seedBudgets(Governorate $governorate, User $admin): void
    {
        $fund = BudgetFund::query()->orderBy('sort_order')->firstOrFail();
        $month = now()->startOfMonth();
        $spentAt = $month->copy()->addDay()->setTime(9, 0)->toDateTimeString();
        $entry = fn (?Governorate $line, ?BudgetFund $to, BudgetEntryKind $kind, CarbonInterface $at, string $amount) => GovernorateBudgetEntry::query()->create([
            'governorate_id' => $line?->id, 'budget_fund_id' => $to?->id, 'kind' => $kind, 'budget_month' => $at->toDateString(),
            'currency' => Currency::Ils->value, 'amount' => $amount, 'entry_date' => $at->toDateString(), 'note' => null, 'created_by' => $admin->id,
        ]);

        $entry($governorate, null, BudgetEntryKind::Monthly, $month->copy()->subMonthNoOverflow(), '300.00');
        $entry($governorate, null, BudgetEntryKind::Monthly, $month, '500.00');
        $entry($governorate, null, BudgetEntryKind::Extra, $month, '100.00');
        $entry(null, $fund, BudgetEntryKind::Monthly, $month, '400.00');

        $this->externalCase($governorate, 7, $admin, [
            'status' => ExternalCaseStatus::Disbursed, 'amount' => 120, 'currency' => Currency::Ils, 'disbursed_at' => $spentAt, 'disbursed_by' => $admin->id,
        ]);
        $paid = $this->study($this->createPerson('دارس الموازنة المصروف', $governorate), 8, 'disbursed', $admin);
        $paid->forceFill(['amount' => 30, 'currency' => Currency::Ils, 'disbursed_at' => $spentAt, 'budget_fund_id' => $fund->id])->save();

        $this->state['budget'] = [
            'fund' => $fund->name,
            'study_fund' => $this->pendingBudgetStudy($governorate, 9, 'دارس الموازنة الأول'),
            'study_warning' => $this->pendingBudgetStudy($governorate, 10, 'دارس الموازنة الثاني'),
            'external' => $this->pendingBudgetExternal($governorate, $admin),
        ];
    }

    /** @return array{id: int, number: int} */
    private function pendingBudgetStudy(Governorate $governorate, int $offset, string $name): array
    {
        $study = $this->study($this->createPerson($name, $governorate), $offset);

        return ['id' => $study->id, 'number' => $study->outgoing_number];
    }

    /**
     * A humanitarian case in the seeded batch, waiting for the committee to confirm its disbursement.
     *
     * @return array{id: int, number: int}
     */
    private function pendingBudgetExternal(Governorate $governorate, User $admin): array
    {
        $case = $this->externalCase($governorate, 11, $admin, [
            'status' => ExternalCaseStatus::InBatch, 'batch_id' => $this->state['external_batch']['id'], 'amount' => 60, 'currency' => Currency::Ils,
        ]);

        return ['id' => $case->id, 'number' => $case->outgoing_number];
    }

    /** Registry members of A for the import specs: the file carries another name for the first two (#264), a wrong cell for the third (fix on the page), and the fourth is saved by the portal exclusion spec. */
    private function seedImportDiffPeople(Governorate $governorate): void
    {
        foreach (['committee' => 'نادر السادس التجريبي', 'portal' => 'هدى السابعة التجريبية', 'portal_fix' => 'ليلى الثامنة التجريبية', 'portal_exclude' => 'سلمى التاسعة التجريبية'] as $key => $name) {
            $person = $this->createPerson($name, $governorate);
            $this->state['import_diff'][$key] = ['name' => $name, 'national_id' => $person->national_id];
        }
    }

    /**
     * Tickets with a history for the ticket-log specs (#230), all of governorate A in the current month: one generated
     * in a batch by the super admin and used by a member with a request, and one revoked after failed attempts.
     */
    private function seedTicketHistory(Governorate $governorate, User $admin): void
    {
        $member = $this->createPerson('عضو سجل التذاكر التجريبي', $governorate);
        $period = now(config('app.business_timezone'))->startOfMonth()->toDateString();
        $batch = IntakeTicketBatch::query()->create(['governorate_id' => $governorate->id, 'period' => $period, 'ticket_count' => 2, 'created_by' => $admin->id]);
        $base = ['governorate_id' => $governorate->id, 'period' => $period, 'batch_id' => $batch->id, 'created_by' => $admin->id];
        $used = IntakeTicket::factory()->create($base + ['status' => IntakeTicketStatus::Used, 'used_at' => now(), 'used_person_id' => $member->id]);
        $request = MemberRequest::factory()->create(['governorate_id' => $governorate->id, 'person_id' => $member->id, 'ticket_id' => $used->id, 'full_name' => $member->full_name]);
        $used->forceFill(['used_request_id' => $request->id])->save();
        IntakeTicket::factory()->create($base + ['status' => IntakeTicketStatus::Revoked, 'revoked_at' => now(), 'failed_attempts' => 3, 'last_failed_at' => now(), 'note' => 'ملاحظة سجل التذاكر']);

        $this->state['ticket_history'] = [
            'governorate_id' => $governorate->id,
            'used_ticket_id' => $used->id,
            'request_id' => $request->id,
            'person' => ['name' => $member->full_name, 'national_id' => $member->national_id],
        ];
    }

    /**
     * Studies for the field-correspondence specs (#280): two disbursed ones of governorate A and one of governorate B, and
     * two pending ones of A (one for an approver, one for a researcher), a pair of disbursed studies of A and B for the mixed letter, and a pair of pending studies of A and B for the bulk delete (#280, 2026-12-22). They are in dollars, which the monthly budget
     * report (shekels) never counts.
     *
     * @param  array{a: Governorate, b: Governorate}  $governorates
     */
    private function seedFieldCorrespondence(array $governorates, User $admin): void
    {
        $plan = [
            'a1' => ['حسام منير الحقلي', $governorates['a'], 60, 'disbursed'],
            'a2' => ['سناء عادل الميداني', $governorates['a'], 61, 'disbursed'],
            'b' => ['منى جابر الجنوبية', $governorates['b'], 63, 'disbursed'],
            'pending' => ['وليد سامي المعلّق', $governorates['a'], 64, 'pending'],
            'pending_ro' => ['لبنى حاتم المنتظرة', $governorates['a'], 65, 'pending'],
            'mix_a' => ['رائد فؤاد السهلي', $governorates['a'], 66, 'disbursed'],
            'mix_b' => ['هالة نبيل الجنوبية', $governorates['b'], 67, 'disbursed'],
            'del_a' => ['عماد صالح الحذفي', $governorates['a'], 68, 'pending'],
            'del_b' => ['رنا سمير الحذفية', $governorates['b'], 69, 'pending'],
        ];
        $state = [];

        foreach ($plan as $key => [$name, $governorate, $offset, $status]) {
            $study = $this->study($this->createPerson($name, $governorate), $offset, $status, $admin);
            $state[$key] = ['id' => $study->id, 'number' => $study->outgoing_number];
        }

        $this->state['field_correspondence'] = $state;
    }

    /**
     * The «عند اللجنة» numbers of the governorate home page (#281): studies the letters of governorate A made, three
     * disbursed (two in shekels, one in dollars) and one rejected. They carry no governorate of their own, so no budget
     * line charges them and the budget specs keep their figures.
     */
    private function seedGovernorateHome(Governorate $governorate, User $admin): void
    {
        $paid = [['ILS', 100, 'سائل الرئيسية الأول'], ['ILS', 150, 'سائل الرئيسية الثاني'], ['USD', 40, 'سائل الرئيسية الثالث']];

        foreach ($paid as $i => [$currency, $amount, $name]) {
            $study = $this->study($this->createPerson($name, $governorate), 180 + $i, 'disbursed', $admin);
            $study->forceFill(['amount' => $amount, 'currency' => Currency::from($currency), 'governorate_id' => null, 'sender_governorate_id' => $governorate->id])->save();
        }

        $rejected = $this->study($this->createPerson('سائل الرئيسية المرفوض', $governorate), 184, 'rejected', $admin);
        $rejected->forceFill(['governorate_id' => null, 'sender_governorate_id' => $governorate->id])->save();

        $this->state['governorate_home'] = ['disbursed' => 3, 'rejected' => 1, 'ils' => '250.00', 'usd' => '40.00'];
    }

    /**
     * The people of the sheet-check spec: one paid once, one with no study, and two namesakes of whom one was paid. The
     * studies are old, in dollars and on no governorate, so no month, budget line or letter of another spec counts them.
     */
    private function seedSheetCheck(Governorate $governorate, User $admin): void
    {
        $person = fn (string $name): Person => $this->createPerson($name, $governorate);
        $paid = $person('غسان رفيق النعناعي');
        $unpaid = $person('نبيلة شوقي الزعتري');
        $twin = $person('مروان طلال الفستقي');
        $person('مروان طلال الفستقي');

        $this->state['sheet_check'] = [
            'paid' => ['name' => $paid->full_name, 'number' => $this->sheetCheckStudy($paid, 190, $admin)->outgoing_number],
            'unpaid' => ['name' => $unpaid->full_name],
            'twin' => ['name' => $twin->full_name, 'national_id' => $twin->national_id],
        ];
        $this->sheetCheckStudy($twin, 191, $admin);
    }

    private function sheetCheckStudy(Person $person, int $offset, User $admin): CaseStudy
    {
        $study = $this->study($person, $offset, 'disbursed', $admin);
        $study->forceFill([
            'amount' => 120, 'currency' => Currency::Usd, 'governorate_id' => null,
            'disbursed_at' => '2025-03-10 09:00:00', 'created_at' => '2025-03-01 09:00:00',
        ])->save();

        return $study;
    }

    /** Their own people: the spec changes their phones, which no other spec may see. */
    private function seedSavedLists(Governorate $governorate): void
    {
        $known = $this->createPerson('رامز وجيه البلوطي', $governorate);
        $near = $this->createPerson('طارق سفيان الخروبي', $governorate);

        $this->state['saved_lists'] = [
            'known' => ['id' => $known->id, 'name' => $known->full_name, 'national_id' => $known->national_id],
            'near' => ['id' => $near->id, 'name' => $near->full_name],
        ];
    }

    /** One person whom the spec's file places in the other governorate. */
    private function seedStructureCheck(Governorate $governorate): void
    {
        $known = $this->createPerson('سليم نادر الصنوبري', $governorate);

        $this->state['structure_check'] = [
            'known' => ['name' => $known->full_name, 'national_id' => $known->national_id],
        ];
    }

    private function writeState(): void
    {
        $path = base_path(self::STATE_FILE);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }

        file_put_contents($path, json_encode($this->state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
