<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListWaitReason;
use App\Enums\SheetNameRelation;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Services\Lookups\LookupMapCache;
use App\Services\SheetCheck\SheetCheckPresenter;
use App\Services\SheetCheck\SheetRow;
use App\Support\BusinessTime;

/** The saved lists as the pages and the JSON answers read them. */
class SavedListPresenter
{
    /** How many rows of each kind the preview shows. */
    private const SAMPLE = 50;

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * The first rows that will be tied to somebody: the preview needs the names of their people.
     *
     * @return list<SavedListVerdict>
     */
    public function linkedSample(SavedListPlan $plan): array
    {
        return [...$this->sample($plan, 'ok'), ...$this->sample($plan, 'differs')];
    }

    /**
     * @param  array<int, array{full_name: string}>  $cards  the people of linkedSample(), by id
     * @return array<string, mixed>
     */
    public function preview(SavedListPlan $plan, array $cards, ?SavedList $savedIn): array
    {
        $file = $plan->file;

        return [
            'file_sha256' => $plan->fileHash,
            'token' => $plan->token,
            'sheets' => $file->sheets,
            'sheet' => $file->sheet,
            'other_sheets' => $file->otherSheets,
            'columns' => [
                'header_row' => $file->columns->headerRow,
                'chosen' => $file->columns->chosen(),
                'list' => $file->columns->list,
            ],
            'needs_columns' => ! $file->columns->usable(),
            'summary' => $plan->summary(),
            'samples' => $this->samples($plan, $cards),
            'ignored' => $file->ignored,
            'unread' => $this->unreadDates($file->rows),
            'saved_in' => $savedIn === null ? null : ['id' => (int) $savedIn->getKey(), 'name' => $savedIn->name],
        ];
    }

    /**
     * @param  array{rows: int, people: int, differs: int, missing: int, choose: int}  $counts
     * @return array<string, mixed>
     */
    public function listItem(SavedList $list, array $counts): array
    {
        return [
            'id' => (int) $list->getKey(),
            'name' => $list->name,
            'rows' => $counts['rows'],
            'people' => $counts['people'],
            'differs' => $counts['differs'],
            'missing' => $counts['missing'],
            'choose' => $counts['choose'],
            'created_by' => $list->creator?->name,
            'created_at' => $list->created_at === null ? '' : BusinessTime::fromUtc($list->created_at)->format('d-m-Y'),
        ];
    }

    /**
     * @param  array{count: int, last_date: string|null, hidden: bool}|null  $aid  null when not shown or nobody is tied
     * @return array<string, mixed>
     */
    public function row(SavedListRow $row, ?array $aid): array
    {
        $date = $row->event_date?->format('Y-m-d');

        return [
            'id' => (int) $row->getKey(),
            'row_number' => $row->row_number,
            'name' => $row->name,
            'national_id_text' => $row->national_id_text,
            'phone_text' => $row->phone_text,
            'event_date' => $date,
            'event_date_label' => SheetCheckPresenter::day($date),
            'event_date_text' => $row->event_date_text,
            'task_text' => $row->task_text,
            'governorate_text' => $row->governorate_text,
            'phone_secondary_text' => $row->phone_secondary_text,
            'sector_text' => $row->sector_text,
            'region_text' => $row->region_text,
            'gender_text' => $row->gender_text,
            'cut' => $row->cut_fields ?? [],
            'status' => $this->status($row),
            'diff' => array_map(fn (string $field): array => ['field' => $field, 'label' => $this->fieldLabel($field)], $row->diff_fields ?? []),
            'wait' => $row->wait_reason === null ? null : ['value' => $row->wait_reason->value, 'label' => $row->wait_reason->label()],
            'link' => $row->link_source === null ? null : ['value' => $row->link_source->value, 'label' => $row->link_source->label()],
            'person' => $row->person === null ? null : $this->person($row->person),
            'aid' => $aid === null ? null : [...$aid, 'last_date' => SheetCheckPresenter::day($aid['last_date'])],
        ];
    }

    /** @return array{fields: list<array<string, string|bool|null>>} */
    public function differences(SavedListDiffVerdict ...$found): array
    {
        return ['fields' => array_values(array_map(fn (SavedListDiffVerdict $one): array => [
            'field' => $one->field,
            'label' => $this->fieldLabel($one->field),
            'file' => $one->file,
            'structure' => $one->structure,
            'can_apply' => $one->canApply(),
            'why_not' => $one->whyNot,
        ], $found))];
    }

    private function status(SavedListRow $row): string
    {
        return match (true) {
            $row->person_id !== null => ($row->diff_fields ?? []) === [] ? 'ok' : 'differs',
            $row->wait_reason === SavedListWaitReason::NotInStructure => 'missing',
            default => 'choose',
        };
    }

    private function fieldLabel(string $field): string
    {
        return (string) __("saved_lists.fields.{$field}");
    }

    /**
     * @param  array{id: int, full_name: string, national_id: string|null, national_id_raw: string|null, birth_date: string|null, phone_primary: string|null, governorate_id: int|null, deleted_at: string|null}  $card
     * @param  array<int, string>|null  $governorates  the lookup map, when the caller has read it
     * @return array{person_id: int, name: string, national_id: string|null, birth_date: string|null, phone: string|null, governorate: string|null, deleted: bool}
     */
    public function card(array $card, ?array $governorates = null): array
    {
        $governorate = $card['governorate_id'];

        return [
            'person_id' => $card['id'],
            'name' => $card['full_name'],
            'national_id' => $card['national_id'] ?? $card['national_id_raw'],
            'birth_date' => SheetCheckPresenter::day($card['birth_date']),
            'phone' => $card['phone_primary'],
            'governorate' => $governorate === null ? null : (($governorates ?? $this->lookups->governorates())[$governorate] ?? null),
            'deleted' => $card['deleted_at'] !== null,
        ];
    }

    /**
     * @param  array{candidates: list<array{person_id: int, relation: SheetNameRelation|null, holds_id: bool, deleted: bool}>, outside: list<array{name: string|null, relation: SheetNameRelation|null, holds_id: bool}>, more: int}  $look
     * @param  array<int, array{id: int, full_name: string, national_id: string|null, national_id_raw: string|null, birth_date: string|null, phone_primary: string|null, governorate_id: int|null, deleted_at: string|null}>  $cards
     * @param  array<int, string>|null  $governorates  as in card()
     * @return array{candidates: list<array<string, mixed>>, outside: list<array{name: string|null, relation: string|null}>, more: int}
     */
    public function candidates(array $look, array $cards, ?array $governorates = null): array
    {
        return [
            'candidates' => array_map(fn (array $candidate): array => [
                ...$this->card($cards[$candidate['person_id']], $governorates),
                'relation' => $candidate['relation']?->label(),
                'holds_id' => $candidate['holds_id'],
            ], $look['candidates']),
            'outside' => array_map(fn (array $outside): array => [
                'name' => $outside['name'],
                'relation' => $outside['relation']?->label(),
            ], $look['outside']),
            'more' => $look['more'],
        ];
    }

    /** @return array{id: int, name: string, national_id: string|null, deleted: bool} */
    private function person(Person $person): array
    {
        return [
            'id' => (int) $person->getKey(),
            'name' => $person->full_name,
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'deleted' => $person->trashed(),
        ];
    }

    /**
     * @param  array<int, array{full_name: string}>  $cards
     * @return array<string, list<array<string, mixed>>>
     */
    private function samples(SavedListPlan $plan, array $cards): array
    {
        $shown = fn (string $status, callable $more): array => array_map(
            fn (SavedListVerdict $verdict): array => ['row' => $verdict->row->row, 'name' => $verdict->row->name, ...$more($verdict)],
            $this->sample($plan, $status),
        );
        $person = fn (SavedListVerdict $verdict): string => $cards[$verdict->personId]['full_name'] ?? '';

        return [
            'ok' => $shown('ok', fn (SavedListVerdict $verdict): array => ['person' => $person($verdict)]),
            'differs' => $shown('differs', fn (SavedListVerdict $verdict): array => [
                'person' => $person($verdict),
                'fields' => array_map($this->fieldLabel(...), $verdict->diff),
            ]),
            'missing' => $shown('missing', fn (SavedListVerdict $verdict): array => ['national_id' => $verdict->row->id]),
            'choose' => $shown('choose', fn (SavedListVerdict $verdict): array => ['reason' => (string) $verdict->reason?->label()]),
        ];
    }

    /** @return list<SavedListVerdict> the first rows that will have this status */
    private function sample(SavedListPlan $plan, string $status): array
    {
        $matching = array_filter($plan->verdicts, fn (SavedListVerdict $verdict): bool => SavedListPlan::status($verdict) === $status);

        return array_slice(array_values($matching), 0, self::SAMPLE);
    }

    /**
     * @param  list<SheetRow>  $rows
     * @return list<array{row: int, name: string|null, text: string}>
     */
    private function unreadDates(array $rows): array
    {
        $unread = array_filter($rows, fn (SheetRow $row): bool => $row->dateText !== null && $row->date === null);

        return array_map(
            fn (SheetRow $row): array => ['row' => $row->row, 'name' => $row->name, 'text' => (string) $row->dateText],
            array_slice(array_values($unread), 0, self::SAMPLE),
        );
    }
}
