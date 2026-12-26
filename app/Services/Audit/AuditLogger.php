<?php

namespace App\Services\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\Person;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * The single writer of the audit trail (FR-AUD-01).
 *
 * Writes are synchronous so an action and its entry commit or roll back together when the caller
 * wraps both in one transaction. Entries carry internal ids and field values only: the fields in
 * `activitylog.default_except_attributes` never reach the table, and an export keeps filter keys,
 * never filter values.
 */
class AuditLogger
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function created(AuditLogName $log, Model $subject, array $attributes = []): void
    {
        $this->write($log, AuditEvent::Created, $subject, ['attributes' => $this->scrub($attributes)]);
    }

    /**
     * The created entries of many subjects in one insert, with the same columns and properties as created() writes
     * one by one (a letter that makes up to 100 studies must not hold its row locks for 100 statements).
     *
     * @param  list<array{0: Model, 1: array<string, mixed>}>  $entries  subject and its attributes
     */
    public function createdMany(AuditLogName $log, array $entries): void
    {
        $this->insertMany(array_map(
            fn (array $entry): array => $this->row($log, AuditEvent::Created, $entry[0], ['attributes' => $this->scrub($entry[1])]),
            $entries,
        ));
    }

    /**
     * The related-change entries of many subjects in one insert; each one is what related() writes.
     *
     * @param  list<array{0: Model, 1: array<string, mixed>, 2: array<string, mixed>}>  $entries  subject, old and new values
     */
    public function relatedMany(AuditLogName $log, array $entries): void
    {
        $this->insertMany(array_map(
            fn (array $entry): array => $this->row($log, AuditEvent::Updated, $entry[0], ['old' => $entry[1], 'attributes' => $entry[2]]),
            $entries,
        ));
    }

    /**
     * Stores the old and new value of the fields that actually changed; nothing when none did.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  list<string>  $personFields  fields of a kept copy of a person that changed too, by name only: their values never enter the log
     * @param  array<string, mixed>  $properties  more facts to keep with the entry
     */
    public function updated(AuditLogName $log, Model $subject, array $old, array $new, array $personFields = [], array $properties = []): void
    {
        $changed = array_keys(array_filter(
            $this->scrub($new),
            fn (mixed $value, string $key): bool => ! array_key_exists($key, $old) || $old[$key] !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($changed === [] && $personFields === []) {
            return;
        }

        $changes = $changed === [] ? [] : [
            'old' => array_intersect_key($old, array_flip($changed)),
            'attributes' => array_intersect_key($new, array_flip($changed)),
        ];

        $this->write($log, AuditEvent::Updated, $subject, $changes, $personFields === [] ? $properties : [...$properties, 'person_fields' => $personFields]);
    }

    /**
     * A change to something the subject owns (an organisational role), kept as one entry of old and new values.
     * Unlike updated(), an entry with no old or no new side is still written: that is an add or a removal.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function related(AuditLogName $log, Model $subject, array $old, array $new): void
    {
        $this->write($log, AuditEvent::Updated, $subject, ['old' => $old, 'attributes' => $new]);
    }

    public function deleted(AuditLogName $log, Model $subject): void
    {
        $this->write($log, AuditEvent::Deleted, $subject);
    }

    public function statusChanged(AuditLogName $log, Model $subject, string $from, string $to): void
    {
        $this->write($log, AuditEvent::StatusChanged, $subject, ['old' => ['status' => $from], 'attributes' => ['status' => $to]]);
    }

    /**
     * A status change that carries a reason and the whole state it replaced (a rejection reason, who disbursed and
     * when), so a revert keeps what it clears.
     *
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $oldValues  more columns the move changes, as they were (the amount of a revert)
     * @param  array<string, mixed>  $newValues  the same columns after the move (the amount of an approval)
     */
    public function statusTransition(AuditLogName $log, Model $subject, string $from, string $to, ?string $reason, array $previous, array $oldValues = [], array $newValues = []): void
    {
        $this->insert($this->transitionRow($log, $subject, $from, $to, $reason, $previous, $oldValues, $newValues));
    }

    /**
     * The status entries of many subjects in one insert; each one is what statusTransition() writes (the Excel import of
     * disbursed studies writes one per study).
     *
     * @param  list<array{0: Model, 1: string, 2: string, 3: array<string, mixed>, 4: array<string, mixed>, 5: array<string, mixed>}>  $entries  subject, from, to, previous state, old values, new values
     */
    public function statusTransitionMany(AuditLogName $log, array $entries): void
    {
        $this->insertMany(array_map(
            fn (array $entry): array => $this->transitionRow($log, $entry[0], $entry[1], $entry[2], null, $entry[3], $entry[4], $entry[5]),
            $entries,
        ));
    }

    /**
     * @param  array<string, mixed>  $previous
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @return array<string, mixed>
     */
    private function transitionRow(AuditLogName $log, Model $subject, string $from, string $to, ?string $reason, array $previous, array $oldValues, array $newValues): array
    {
        return $this->row(
            $log,
            AuditEvent::StatusChanged,
            $subject,
            ['old' => ['status' => $from] + $oldValues, 'attributes' => ['status' => $to] + $newValues],
            array_filter(['reason' => $reason, 'previous' => $previous], fn (mixed $value): bool => $value !== null),
        );
    }

    /**
     * A subject-level event with no field diff (deactivated, password reset, roles changed, ...).
     *
     * @param  array<string, mixed>  $properties
     */
    public function event(AuditLogName $log, AuditEvent $event, ?Model $subject = null, array $properties = []): void
    {
        $this->write($log, $event, $subject, [], $properties);
    }

    /**
     * Logs an export: the table, the filter keys in use, the length of free text (never the text), the row count.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $details  more facts to keep with the entry, e.g. the format and the columns
     */
    public function exported(string $table, array $filters, int $rows, array $details = []): void
    {
        $this->write(AuditLogName::Export, AuditEvent::Exported, null, [], $this->exportFacts($table, $filters) + ['rows' => $rows] + $details);
    }

    /**
     * Logs an export the concurrency limit refused: same shape as a finished one, no rows, and the reason.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $details
     */
    public function exportRefused(string $table, array $filters, string $reason, array $details = []): void
    {
        $this->write(AuditLogName::Export, AuditEvent::Exported, null, [], $this->exportFacts($table, $filters) + [
            'rows' => 0,
            'refused' => $reason,
        ] + $details);
    }

    /**
     * The table, the filter keys in use and the length of free text (never the text) shared by every export entry.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function exportFacts(string $table, array $filters): array
    {
        $used = array_filter($filters, fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

        return [
            'table' => $table,
            'filter_keys' => array_keys($used),
            'text_lengths' => array_map(
                fn (string $text): int => mb_strlen($text),
                array_filter($used, 'is_string'),
            ),
        ];
    }

    /**
     * Records the wipe of the audit trail. It is written even when `activitylog.enabled` is off: this entry is
     * the proof of the wipe, so it can never be skipped.
     */
    public function auditLogWiped(int $rows): void
    {
        $causer = auth()->user();

        $this->persist([
            'log_name' => AuditLogName::AuditLog->value,
            'event' => AuditEvent::Wiped->value,
            'causer_type' => $causer?->getMorphClass(),
            'causer_id' => $causer?->getAuthIdentifier(),
            'properties' => ['rows' => $rows],
        ]);
    }

    /**
     * An authentication event. Only an internal user id and the address are stored, never the password or the typed username.
     */
    public function auth(AuditEvent $event, ?int $userId, ?string $ip, ?string $method = null): void
    {
        $this->insert([
            'log_name' => AuditLogName::Auth->value,
            'event' => $event->value,
            'subject_type' => $userId === null ? null : User::class,
            'subject_id' => $userId,
            'causer_type' => $userId === null ? null : User::class,
            'causer_id' => $userId,
            'properties' => array_filter(['ip' => $ip, 'method' => $method], fn (?string $value): bool => $value !== null),
        ]);
    }

    /**
     * Records that a user opened a person's details (queued by RecordPersonView).
     */
    public function personViewed(int $personId, ?int $userId, CarbonInterface $at): void
    {
        $this->insert([
            'log_name' => AuditLogName::PersonView->value,
            'event' => AuditEvent::Viewed->value,
            'subject_type' => Person::class,
            'subject_id' => $personId,
            'causer_type' => $userId === null ? null : User::class,
            'causer_id' => $userId,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $changes
     * @param  array<string, mixed>  $properties
     */
    private function write(AuditLogName $log, AuditEvent $event, ?Model $subject, array $changes = [], array $properties = []): void
    {
        $this->insert($this->row($log, $event, $subject, $changes, $properties));
    }

    /**
     * @param  array<string, array<string, mixed>>  $changes
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function row(AuditLogName $log, AuditEvent $event, ?Model $subject, array $changes = [], array $properties = []): array
    {
        $causer = auth()->user();

        return [
            'log_name' => $log->value,
            'event' => $event->value,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'causer_type' => $causer?->getMorphClass(),
            'causer_id' => $causer?->getAuthIdentifier(),
            'attribute_changes' => $changes === [] ? null : array_map($this->scrub(...), $changes),
            'properties' => $properties === [] ? null : $properties,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertMany(array $rows): void
    {
        if ($rows === [] || ! config('activitylog.enabled')) {
            return;
        }

        $at = now()->toDateTimeString();

        foreach (array_chunk($rows, 500) as $chunk) {
            Activity::query()->insert(array_map(fn (array $row): array => [
                ...$row,
                'description' => $row['log_name'].'.'.$row['event'],
                'attribute_changes' => $row['attribute_changes'] === null ? null : Json::encode($row['attribute_changes']),
                'properties' => $row['properties'] === null ? null : Json::encode($row['properties']),
                'created_at' => $at,
                'updated_at' => $at,
            ], $chunk));
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function insert(array $row): void
    {
        if (! config('activitylog.enabled')) {
            return;
        }

        $this->persist($row);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function persist(array $row): void
    {
        $row['description'] = $row['log_name'].'.'.$row['event'];

        Activity::query()->create($row);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function scrub(array $attributes): array
    {
        return array_diff_key($attributes, array_flip(config('activitylog.default_except_attributes')));
    }
}
