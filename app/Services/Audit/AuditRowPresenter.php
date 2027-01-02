<?php

namespace App\Services\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Models\User;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\Lang;
use Spatie\Activitylog\Models\Activity;

/** Turns one audit entry into what the screen and the Excel export show. */
class AuditRowPresenter
{
    public function __construct(
        private readonly PersonChangeTranslator $person,
        private readonly AuditChangeTranslator $generic,
        private readonly AuditExportDetailTranslator $exports,
    ) {}

    /**
     * Call with the entries of a page before presenting them, so the names they show are read in one query.
     *
     * @param  iterable<Activity>  $entries
     */
    public function prime(iterable $entries): void
    {
        $ids = [];

        foreach ($entries as $entry) {
            if (AuditSubjectType::fromModelClass($entry->subject_type) !== AuditSubjectType::CaseStudy) {
                continue;
            }

            $changes = $entry->attribute_changes?->toArray() ?? [];
            array_push($ids, (int) data_get($changes, 'old.person_id'), (int) data_get($changes, 'attributes.person_id'));
        }

        $this->generic->primePersonNames(array_values(array_filter($ids)));
    }

    /**
     * @return array<string, mixed>
     */
    public function forScreen(Activity $entry): array
    {
        return [
            'id' => $entry->id,
            'at' => $entry->created_at === null ? null : BusinessTime::fromUtc($entry->created_at)->format('d-m-Y H:i'),
            'log' => AuditLogName::tryFrom((string) $entry->log_name)?->label() ?? (string) $entry->log_name,
            'event' => AuditEvent::tryFrom((string) $entry->event)?->label() ?? (string) $entry->event,
            'user' => $this->userName($entry),
            'subject' => $this->subjectLabel($entry),
            'changes' => $this->changes($entry),
            'details' => $this->details($entry),
        ];
    }

    /**
     * @return list<string|int|null>
     */
    public function forExport(Activity $entry): array
    {
        $row = $this->forScreen($entry);
        $lines = array_map(
            fn (array $change): string => __('audit.change', ['field' => $change['field'], 'old' => $change['old'], 'new' => $change['new']]),
            $row['changes'],
        );

        return [
            $row['at'],
            $row['user'],
            $row['log'],
            $row['event'],
            $row['subject'],
            implode("\n", [...$lines, ...$row['details']]),
        ];
    }

    private function userName(Activity $entry): string
    {
        $causer = $entry->causer;

        return $causer instanceof User ? $causer->name : __('audit.system');
    }

    private function subjectLabel(Activity $entry): ?string
    {
        if ($entry->subject_id === null) {
            return null;
        }

        $type = AuditSubjectType::fromModelClass($entry->subject_type)?->label() ?? class_basename((string) $entry->subject_type);

        return $type.' #'.$entry->subject_id;
    }

    /**
     * @return list<array{field: string, old: string, new: string}>
     */
    private function changes(Activity $entry): array
    {
        $old = $entry->attribute_changes?->get('old') ?? [];
        $new = $entry->attribute_changes?->get('attributes') ?? [];
        $changes = [];
        $subject = AuditSubjectType::fromModelClass($entry->subject_type);
        $ofPerson = $subject === AuditSubjectType::Person;

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
            $field = (string) $field;
            $changes[] = $ofPerson
                ? [
                    'field' => $this->person->label($field),
                    'old' => $this->person->value($field, $old[$field] ?? null),
                    'new' => $this->person->value($field, $new[$field] ?? null),
                ]
                : [
                    'field' => $this->generic->label($field, $subject),
                    'old' => $this->generic->value($field, $old[$field] ?? null, $subject),
                    'new' => $this->generic->value($field, $new[$field] ?? null, $subject),
                ];
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    private function details(Activity $entry): array
    {
        $details = [];
        $subject = AuditSubjectType::fromModelClass($entry->subject_type);

        $properties = $entry->properties?->toArray() ?? [];
        $ofExport = $entry->log_name === AuditLogName::Export->value;

        foreach ($properties as $key => $value) {
            $text = $ofExport ? $this->exports->detail((string) $key, $value, $properties) : null;
            $details[] = $this->detailLabel((string) $key).': '.($text ?? $this->detailValue((string) $key, $value, $subject));
        }

        return $details;
    }

    private function detailLabel(string $key): string
    {
        return Lang::has("audit.details.$key") ? (string) trans("audit.details.$key") : $key;
    }

    private function detailValue(string $key, mixed $value, ?AuditSubjectType $subject): string
    {
        return $this->generic->detail($key, $value, $subject);
    }
}
