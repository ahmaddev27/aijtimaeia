<?php

namespace App\Services\Audit;

use App\Enums\AuditSubjectType;
use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Enums\ExternalCaseStatus;
use App\Enums\HousingType;
use App\Enums\ImportRunStatus;
use App\Enums\LookupType;
use App\Enums\MartyrLinkStatus;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\BudgetFund;
use App\Repositories\Contracts\BudgetFundRepository;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Lang;

/**
 * Arabic field labels and value labels for the audited objects that are not persons (lookups, roles, settings,
 * users, case studies, ...). A person's change goes through PersonChangeTranslator; this class falls back to it for
 * the fields both share (lookup parents, dates), so no label is written twice.
 */
class AuditChangeTranslator
{
    private const BOOLEAN_FIELDS = ['is_active', 'exempt', 'intake_open'];

    /** @var array<int, string>|null the names of the funds by id, read once and only for an entry that holds one */
    private ?array $fundNames = null;

    /** @var array<int, string> names by person id, read for display only: an entry keeps the id */
    private array $personNames = [];

    public function __construct(
        private readonly PersonChangeTranslator $person,
        private readonly BudgetFundRepository $funds,
        private readonly CaseStudyListRepository $people,
    ) {}

    /**
     * Reads the names a page of entries needs in one query.
     *
     * @param  list<int>  $ids
     */
    public function primePersonNames(array $ids): void
    {
        $missing = array_values(array_diff(array_unique($ids), array_keys($this->personNames)));

        foreach ($this->people->personContacts($missing) as $id => $person) {
            $this->personNames[(int) $id] = (string) $person->full_name;
        }
    }

    public function label(string $field, ?AuditSubjectType $subject = null): string
    {
        // A study has one person, so the field reads as whose name it is.
        if ($field === 'person_id' && $subject === AuditSubjectType::CaseStudy) {
            return (string) trans('case_study_person.audit_field');
        }

        $key = 'audit.fields.'.str_replace('.', '_', $field);

        return Lang::has($key) ? (string) trans($key) : $this->person->label($field);
    }

    public function value(string $field, mixed $value, ?AuditSubjectType $subject = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match (true) {
            is_bool($value), in_array($field, self::BOOLEAN_FIELDS, true) => __(filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'audit.yes' : 'audit.no'),
            default => $this->named($field, $value, $subject) ?? $this->person->value($field, $value),
        };
    }

    /** A value of the `properties` column: lists become labelled items joined with «، », never JSON. */
    public function detail(string $key, mixed $value, ?AuditSubjectType $subject = null): string
    {
        if (is_array($value)) {
            return $this->items($key, $value, $subject);
        }

        return match ($key) {
            'key' => is_string($value) ? $this->label($value) : $this->value($key, $value, $subject),
            'action' => Lang::has("audit.actions.$value") ? (string) trans("audit.actions.$value") : (string) $value,
            default => $this->value($key, $value, $subject),
        };
    }

    /** @param  array<array-key, mixed>  $items */
    private function items(string $key, array $items, ?AuditSubjectType $subject): string
    {
        if ($items === []) {
            return '—';
        }

        $parts = array_is_list($items)
            ? array_map(fn (mixed $item): string => $this->listItem($key, $item), $items)
            : array_map(fn (mixed $item, int|string $name): string => $this->label((string) $name).': '.$this->detail((string) $name, $item, $subject), $items, array_keys($items));

        return implode('، ', $parts);
    }

    private function listItem(string $key, mixed $item): string
    {
        $text = is_scalar($item) ? (string) $item : (string) json_encode($item, JSON_UNESCAPED_UNICODE);

        return match ($key) {
            'fields', 'filter_keys', 'columns', 'person_fields' => $this->label($text),
            'granted', 'revoked', 'permissions' => Permission::tryFrom($text)?->label() ?? $this->legacy('permissions', $text),
            'roles' => RoleName::tryFrom($text)?->label() ?? $text,
            default => $text,
        };
    }

    private function named(string $field, mixed $value, ?AuditSubjectType $subject): ?string
    {
        $raw = (string) (is_scalar($value) ? $value : '');

        return match ($field) {
            'type' => LookupType::tryFrom($raw)?->singularLabel(),
            'status' => $this->status($raw, $subject),
            'resolution' => DataReviewResolution::tryFrom($raw)?->label(),
            'housing_type' => HousingType::tryFrom($raw)?->label(),
            'sender_type' => CaseStudySenderType::tryFrom($raw)?->label(),
            'currency', 'rent_currency' => Currency::tryFrom($raw)?->label(),
            'disbursed_at' => $this->businessDay($raw),
            'budget_fund_id' => $this->fundName((int) $raw),
            'person_id' => $subject === AuditSubjectType::CaseStudy ? $this->personName((int) $raw) : null,
            'letter.header_mode' => Lang::has("audit.header_modes.$raw") ? (string) trans("audit.header_modes.$raw") : null,
            default => null,
        };
    }

    /** A soft-deleted person keeps their name; one that no longer exists shows the id alone. */
    private function personName(int $id): string
    {
        $this->primePersonNames([$id]);

        return isset($this->personNames[$id]) ? "{$this->personNames[$id]} (#$id)" : "#$id";
    }

    /** A fund that was switched off since keeps its name here: the payment was charged to it. */
    private function fundName(int $id): ?string
    {
        $this->fundNames ??= $this->funds->all()->mapWithKeys(fn (BudgetFund $fund): array => [$fund->id => $fund->name])->all();

        return $this->fundNames[$id] ?? null;
    }

    /** The day of a stored moment, as the study page shows a payment; a text that is no moment stays as it is. */
    private function businessDay(string $moment): ?string
    {
        return strtotime($moment) === false ? null : BusinessTime::fromUtc(CarbonImmutable::parse($moment))->format('d-m-Y');
    }

    private function status(string $value, ?AuditSubjectType $subject): ?string
    {
        return match ($subject) {
            AuditSubjectType::DataReview => DataReviewStatus::tryFrom($value)?->label(),
            AuditSubjectType::ImportRun => ImportRunStatus::tryFrom($value)?->label(),
            AuditSubjectType::ExternalCase => ExternalCaseStatus::tryFrom($value)?->label() ?? $this->legacy('external_case_statuses', $value, null),
            AuditSubjectType::Martyr => MartyrLinkStatus::tryFrom($value)?->label(),
            default => CaseStudyStatus::tryFrom($value)?->label(),
        };
    }

    /** Old entries keep values the system no longer has (#365): they read in Arabic, never as a raw key. */
    private function legacy(string $group, string $value, ?string $fallback = ''): ?string
    {
        // A permission name holds a dot, which the language files forbid in a key: the dot is an underscore there.
        $map = trans("audit.legacy.$group");
        $key = str_replace('.', '_', $value);

        return is_array($map) && isset($map[$key]) ? (string) $map[$key] : ($fallback === '' ? $value : $fallback);
    }
}
