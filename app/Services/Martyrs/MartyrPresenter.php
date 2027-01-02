<?php

namespace App\Services\Martyrs;

use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrRank;
use App\Models\Martyr;
use App\Models\MartyrUpdate;
use App\Support\NationalId;

/** Shapes a martyr record, its pending update and its history for the staff pages. */
class MartyrPresenter
{
    private const SECTIONS = [
        'personal' => ['full_name', 'birth_date', 'martyrdom_date', 'gender', 'marital_status'],
        'employment' => ['is_employed', 'employer', 'job_title', 'salary', 'salary_currency'],
        'organisation' => ['governorate_id', 'rank', 'rank_other', 'org_area'],
        'agent' => ['agent_name', 'agent_relation', 'agent_national_id', 'agent_phone', 'agent_phone_alt'],
        'residence' => [
            'housing_status', 'address', 'before_governorate_id', 'before_area', 'family_governorate_id',
            'family_area', 'info_source',
        ],
    ];

    public function __construct(private readonly MartyrValuePresenter $display) {}

    /** @return array<string, mixed> */
    public function row(Martyr $martyr): array
    {
        return [
            'id' => $martyr->id,
            'national_id' => $martyr->national_id,
            'id_problem' => $this->idProblem($martyr->national_id),
            'full_name' => $martyr->full_name,
            'governorate' => $this->display->governorate($martyr->governorate_id),
            'rank' => $martyr->rank === MartyrRank::Other ? ($martyr->rank_other ?? $martyr->rank->label()) : $martyr->rank?->label(),
            'martyrdom_date' => $martyr->martyrdom_date?->format('Y-m-d'),
            'agent_name' => $martyr->agent_name,
            'agent_phone' => $martyr->agent_phone,
            'link_status' => $this->status($martyr->link_status),
            'updated_at' => $martyr->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Martyr $martyr): array
    {
        $data = MartyrFormData::fromMartyr($martyr);

        return [
            'id' => $martyr->id,
            'national_id' => $martyr->national_id,
            'id_problem' => $this->idProblem($martyr->national_id),
            'link_status' => $this->status($martyr->link_status),
            'import_note' => $martyr->import_note,
            'sections' => $this->sections($data),
            'spouses' => $this->display->relatives($data->spouses),
            'children' => $this->display->relatives($data->children),
        ];
    }

    /** The family cannot open the public form with an id that is missing or wrong, so staff must see it. */
    private function idProblem(?string $nationalId): ?string
    {
        return match (true) {
            $nationalId === null => (string) __('martyrs_admin.id_problems.missing'),
            ! NationalId::hasValidChecksum($nationalId) => (string) __('martyrs_admin.id_problems.wrong'),
            default => null,
        };
    }

    /** @return array<string, mixed> what the sent update would change in the stored record */
    public function pending(Martyr $martyr, MartyrUpdate $update): array
    {
        $stored = MartyrFormData::fromMartyr($martyr);
        $sent = MartyrFormData::fromArray($update->data);

        return [
            'id' => $update->id,
            'submitted_at' => $update->created_at?->toIso8601String(),
            'changes' => $this->changes($stored, $sent),
            'spouses' => $this->display->relatives($sent->spouses),
            'children' => $this->display->relatives($sent->children),
            'family_changed' => $stored->spouses !== $sent->spouses || $stored->children !== $sent->children,
        ];
    }

    /** @return array<string, mixed> */
    public function history(MartyrUpdate $update): array
    {
        return [
            'id' => $update->id,
            'status' => ['value' => $update->status->value, 'label' => $update->status->label()],
            'submitted_at' => $update->created_at?->toIso8601String(),
            'reviewed_at' => $update->reviewed_at?->toIso8601String(),
            'reviewer' => $update->reviewer?->name,
            'note' => $update->review_note,
        ];
    }

    /** @return array{value: string, label: string} */
    private function status(MartyrLinkStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label()];
    }

    /** @return list<array{title: string, rows: list<array{label: string, value: string|null}>}> */
    private function sections(MartyrFormData $data): array
    {
        return array_map(fn (string $key, array $fields): array => [
            'title' => (string) __('martyrs_admin.sections.'.$key),
            'rows' => array_map(fn (string $field): array => [
                'label' => $this->label($field),
                'value' => $this->display->value($field, $data->fields[$field]),
            ], $fields),
        ], array_keys(self::SECTIONS), array_values(self::SECTIONS));
    }

    /** @return list<array{label: string, before: string|null, after: string|null}> */
    private function changes(MartyrFormData $stored, MartyrFormData $sent): array
    {
        $changed = array_filter(MartyrFormData::FIELDS, fn (string $field): bool => $stored->fields[$field] !== $sent->fields[$field]);

        return array_values(array_map(fn (string $field): array => [
            'label' => $this->label($field),
            'before' => $this->display->value($field, $stored->fields[$field]),
            'after' => $this->display->value($field, $sent->fields[$field]),
        ], $changed));
    }

    private function label(string $field): string
    {
        return (string) __('martyrs.attributes.'.$field);
    }
}
