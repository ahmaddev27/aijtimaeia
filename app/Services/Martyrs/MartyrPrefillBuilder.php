<?php

namespace App\Services\Martyrs;

use App\Models\Martyr;

/** The values of the martyr form as the browser holds them: every field a string, '' for empty. */
class MartyrPrefillBuilder
{
    /** @return array<string, mixed> MartyrFormValues: the fields plus `spouses` and `children` */
    public function values(Martyr $martyr): array
    {
        return $this->strings(MartyrFormData::fromMartyr($martyr));
    }

    /** @return array<string, mixed> the empty form of the staff create page */
    public function blank(): array
    {
        return $this->strings(MartyrFormData::fromArray([]));
    }

    /** @return array<string, mixed> */
    private function strings(MartyrFormData $data): array
    {
        $text = fn (mixed $value): string => is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        $rows = fn (array $list): array => array_map(fn (array $row): array => array_map($text, $row), $list);

        return [...array_map($text, $data->fields), 'spouses' => $rows($data->spouses), 'children' => $rows($data->children)];
    }
}
