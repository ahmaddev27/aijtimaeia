<?php

namespace App\Services\Martyrs\Import;

use App\Enums\HousingStatus;
use App\Enums\IdStatus;
use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrRank;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Support\ArabicNormalizer;
use App\Support\PhoneNormalizer;

/** Turns one row of the list into the columns of a martyr (brief: mapping of the five layouts). */
final class MartyrRowMapper
{
    private const NOTE_LABELS = [
        'status' => 'الحالة', 'notes' => 'ملاحظات', 'sector' => 'قاطع', 'phone' => 'جوال الشهيد',
        'marital' => 'الحالة الاجتماعية', 'governorate' => 'المحافظة',
    ];

    /**
     * @param  list<mixed>  $cells
     * @param  array<string, int>  $governorates  normalized name => id
     * @return MartyrImportRow|null null when the row names nobody
     */
    public function map(string $ref, array $cells, MartyrColumns $columns, array $governorates, ?int $governorateId): ?MartyrImportRow
    {
        $text = fn (string $field): string => MartyrValueParser::text($columns->cell($cells, $field));
        $name = mb_substr($text('name'), 0, 150);
        if ($name === '') {
            return null;
        }

        $warnings = [];
        $found = $this->governorate($text('governorate'), $governorates);
        $attributes = [
            'full_name' => $name,
            'search_name' => ArabicNormalizer::forSearch($name),
            'governorate_id' => $found ?? $governorateId,
            'link_status' => MartyrLinkStatus::Open->value,
        ] + $this->identity($columns, $cells, $warnings)
            + $this->rank($text('title'), $warnings)
            + $this->personal($columns, $cells, $warnings)
            + $this->agent($columns, $cells, $warnings)
            + $this->residence($text('displacement'));

        if ($found === null && $text('governorate') !== '') {
            $warnings[] = 'unknown_governorate';
        }

        $attributes['import_note'] = $this->note($columns, $cells, $found !== null, $attributes['marital_status'] !== null);

        return new MartyrImportRow($ref, $attributes, $warnings);
    }

    /** @param  array<string, int>  $governorates */
    private function governorate(string $name, array $governorates): ?int
    {
        $normalized = ArabicNormalizer::forSearch($name);

        return $normalized === '' ? null : ($governorates[$normalized] ?? $governorates[ArabicNormalizer::forSearch('محافظة '.$name)] ?? null);
    }

    /**
     * @param  list<mixed>  $cells
     * @param  list<string>  $warnings
     * @return array{national_id: ?string}
     */
    private function identity(MartyrColumns $columns, array $cells, array &$warnings): array
    {
        [$id, $status] = MartyrValueParser::nationalId($columns->cell($cells, 'id'));
        $warning = match ($status) {
            IdStatus::InvalidChecksum => 'bad_check_digit',
            IdStatus::InvalidFormat => $id === null ? 'unreadable_id' : 'malformed_id',
            default => null,
        };
        $warning === null || $warnings[] = $warning;

        return ['national_id' => $id];
    }

    /**
     * @param  list<string>  $warnings
     * @return array{rank: ?string, rank_other: ?string}
     */
    private function rank(string $title, array &$warnings): array
    {
        [$rank, $other] = MartyrValueParser::rank($title);
        $rank !== MartyrRank::Other || $warnings[] = 'other_rank';

        return ['rank' => $rank?->value, 'rank_other' => $other];
    }

    /**
     * @param  list<mixed>  $cells
     * @param  list<string>  $warnings
     * @return array{martyrdom_date: ?string, marital_status: ?string, gender: ?string}
     */
    private function personal(MartyrColumns $columns, array $cells, array &$warnings): array
    {
        $date = CaseImportConverter::date($columns->cell($cells, 'martyrdom_date'));
        ! $date->failed() || $warnings[] = 'unreadable_date';

        $marital = MartyrValueParser::text($columns->cell($cells, 'marital'));
        $status = MartyrValueParser::maritalStatus($marital);
        $marital === '' || $status !== null || $warnings[] = 'unreadable_marital';

        $gender = MartyrValueParser::gender(
            $marital,
            MartyrValueParser::text($columns->cell($cells, 'status')),
            MartyrValueParser::text($columns->cell($cells, 'relation')),
        );

        return ['martyrdom_date' => $date->value, 'marital_status' => $status?->value, 'gender' => $gender?->value];
    }

    /**
     * @param  list<mixed>  $cells
     * @param  list<string>  $warnings
     * @return array<string, ?string>
     */
    private function agent(MartyrColumns $columns, array $cells, array &$warnings): array
    {
        [$id] = MartyrValueParser::nationalId($columns->cell($cells, 'agent_id'));
        [$phone, $alternative, $readable] = MartyrValueParser::phones($columns->cell($cells, 'agent_phone'));
        $readable || $warnings[] = 'invalid_phone';

        return [
            'agent_name' => $this->limited($columns->cell($cells, 'agent_name'), 150),
            'agent_relation' => $this->limited($columns->cell($cells, 'relation'), 60),
            'agent_national_id' => $id,
            'agent_phone' => $phone,
            'agent_phone_alt' => $alternative,
        ];
    }

    /** @return array{family_area: ?string, housing_status: ?string} */
    private function residence(string $displacement): array
    {
        return [
            'family_area' => $displacement === '' ? null : mb_substr($displacement, 0, 150),
            'housing_status' => $displacement === '' ? null : HousingStatus::Displaced->value,
        ];
    }

    private function limited(mixed $cell, int $length): ?string
    {
        $text = mb_substr(MartyrValueParser::text($cell), 0, $length);

        return $text === '' ? null : $text;
    }

    /**
     * What the file holds and no column does.
     *
     * @param  list<mixed>  $cells
     */
    private function note(MartyrColumns $columns, array $cells, bool $governorateStored, bool $maritalStored): ?string
    {
        $parts = [];
        foreach (self::NOTE_LABELS as $field => $label) {
            $cell = $columns->cell($cells, $field);
            // A numeric phone cell lost its leading zero.
            $value = ($field === 'phone' ? PhoneNormalizer::normalize($cell) : null) ?? MartyrValueParser::text($cell);
            $kept = ($field === 'governorate' && $governorateStored) || ($field === 'marital' && $maritalStored)
                || ($field === 'status' && in_array(ArabicNormalizer::forSearch($value), ['', 'شهيد', 'شهيده'], true));

            if ($value !== '' && ! $kept) {
                $parts[] = $label.': '.$value;
            }
        }

        return $parts === [] ? null : mb_substr(implode(' | ', $parts), 0, 500);
    }
}
