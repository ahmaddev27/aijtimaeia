<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\Contracts\HasArabicLabel;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Models\BudgetFund;
use App\Repositories\Contracts\BudgetFundRepository;
use App\Services\Lookups\LookupMapCache;
use BackedEnum;

/**
 * The values each list column of an import accepts, in the words the file uses. The template's «القيم المسموحة» sheet
 * and the correction fields of the import pages read the same lists, so what the page offers is what the check accepts.
 */
class ImportAllowedValues
{
    /** @var list<string> the lists of the case-study template, in the order of its sheet */
    public const CASE_STUDY_KEYS = ['governorate', 'disbursement_source', 'marital_status', 'gender', 'currency', 'committee'];

    /** @var list<string> the lists of the governorate's own template */
    public const GOVERNORATE_KEYS = ['housing_type', 'marital_status', 'gender', 'currency'];

    public function __construct(private readonly LookupMapCache $lookups, private readonly BudgetFundRepository $funds) {}

    /**
     * @param  list<string>  $keys
     * @return array<string, list<string>> column key => allowed values, in the order the lists are defined here
     */
    public function lists(array $keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    /** @return array<string, list<string>> */
    private function all(): array
    {
        $governorates = array_values($this->lookups->governorates());

        return [
            'governorate' => $governorates,
            // A «جهة الصرف» is a governorate or a fund, so its column lists both, in the order of the disbursement dialog.
            'disbursement_source' => [...$governorates, ...$this->funds->active()->map(fn (BudgetFund $fund): string => $fund->name)->values()->all()],
            'housing_type' => $this->labels(HousingType::cases()),
            'marital_status' => $this->labels(MaritalStatus::cases()),
            'gender' => $this->labels(Gender::cases()),
            'currency' => $this->labels(Currency::cases()),
            'committee' => array_values($this->lookups->activeCommittees()),
        ];
    }

    /**
     * @param  list<HasArabicLabel&BackedEnum>  $cases
     * @return list<string>
     */
    private function labels(array $cases): array
    {
        return array_map(fn (HasArabicLabel $case): string => $case->label(), $cases);
    }
}
