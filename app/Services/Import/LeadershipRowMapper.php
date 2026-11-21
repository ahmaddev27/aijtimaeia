<?php

namespace App\Services\Import;

use App\Enums\Gender;
use App\Enums\RoleSource;
use App\Support\ArabicNormalizer;

/** Committee falls back to the sheet name, then to the text above the header; gender is read only here. */
final class LeadershipRowMapper extends RowMapper
{
    private const GENDERS = [
        'ذكر' => Gender::Male, 'm' => Gender::Male, 'male' => Gender::Male,
        'انثي' => Gender::Female, 'انثى' => Gender::Female, 'f' => Gender::Female, 'female' => Gender::Female,
    ];

    public function source(): RoleSource
    {
        return RoleSource::Leadership;
    }

    protected function refine(array $fields, SheetLayout $layout, array &$warnings): array
    {
        $fields['committee'] ??= $this->isTotalSheet($layout->sheet) ? null : $this->text($layout->sheet);
        $fields['committee'] ??= $layout->topRowText;
        $fields['gender'] = $this->gender($fields['gender'], $warnings);

        return $fields;
    }

    private function isTotalSheet(string $sheet): bool
    {
        return ArabicNormalizer::forSearch($sheet) === ArabicNormalizer::forSearch((string) config('import.total_sheet'));
    }

    /** @param  list<string>  $warnings */
    private function gender(mixed $value, array &$warnings): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $gender = self::GENDERS[ArabicNormalizer::forSearch($value)] ?? null;
        $gender === null ? $warnings[] = 'gender_unknown' : null;

        return $gender?->value;
    }
}
