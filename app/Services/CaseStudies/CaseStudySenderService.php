<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudySenderType;
use App\Models\CaseStudy;
use App\Models\Committee;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Validation\ValidationException;

/**
 * The sending party of a study (issue #246). The form posts a type, a committee id or a typed name; this class
 * turns that into the three stored columns. `sender_name` is the printed name, copied when the study is saved, so
 * renaming a committee later never changes a letter that was already printed. Names come from the cached lookup map.
 */
class CaseStudySenderService
{
    public const COLUMNS = ['sender_type', 'sender_committee_id', 'sender_name'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * The committees the form offers: active ones, by name. An edit also lists the study's own committee, marked
     * when it is no longer active, so it can be kept.
     *
     * @return list<array{id: int, name: string}>
     */
    public function committeeOptions(?int $currentId = null): array
    {
        $names = $this->lookups->activeCommittees();
        if ($currentId !== null && ! isset($names[$currentId]) && isset($this->lookups->committees()[$currentId])) {
            $names[$currentId] = $this->lookups->committees()[$currentId].' (معطّلة)';
        }
        $items = array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($names), $names);
        usort($items, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $items;
    }

    /**
     * The columns to store for validated form fields.
     *
     * @param  array<string, mixed>  $fields  sender_type, sender_committee_id and sender_name as validated
     * @param  CaseStudy|null  $current  the study being edited: a committee it already has keeps its printed name
     * @return array{sender_type: string|null, sender_committee_id: int|null, sender_name: string|null}
     */
    public function resolve(array $fields, ?CaseStudy $current = null): array
    {
        $type = CaseStudySenderType::tryFrom((string) ($fields['sender_type'] ?? ''));

        return match ($type) {
            CaseStudySenderType::Committee => $this->committee((int) ($fields['sender_committee_id'] ?? 0), $current),
            CaseStudySenderType::Other => [
                'sender_type' => $type->value,
                'sender_committee_id' => null,
                'sender_name' => trim((string) ($fields['sender_name'] ?? '')),
            ],
            null => ['sender_type' => null, 'sender_committee_id' => null, 'sender_name' => null],
        };
    }

    /** @return array{sender_type: string|null, sender_committee_id: int|null, sender_name: string|null} */
    private function committee(int $id, ?CaseStudy $current): array
    {
        $kept = $current?->sender_committee_id === $id && $current->sender_name !== null;

        return [
            'sender_type' => CaseStudySenderType::Committee->value,
            'sender_committee_id' => $id,
            'sender_name' => $kept ? $current->sender_name : $this->committeeName($id),
        ];
    }

    /** A stale cached map must never leave a committee study without its printed name. */
    private function committeeName(int $id): string
    {
        $name = $this->lookups->committees()[$id] ?? Committee::query()->whereKey($id)->value('name');

        return is_string($name) ? $name : throw ValidationException::withMessages(['sender_committee_id' => __('case_study_create.errors.sender_committee_missing')]);
    }
}
