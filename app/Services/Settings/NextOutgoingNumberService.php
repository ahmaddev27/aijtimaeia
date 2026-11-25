<?php

namespace App\Services\Settings;

use App\Enums\AuditLogName;
use App\Repositories\Contracts\DocumentSequenceRepository;
use App\Services\Audit\AuditLogger;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lets the admin choose the outgoing number of the next case study, for the current business year only.
 *
 * The sequence never goes down: N must be above last_number and above every number already used in the year,
 * soft-deleted studies included, so a deleted study's number is never handed out again. The year row is locked
 * with FOR UPDATE, the same lock a save takes in OutgoingNumberService::next().
 */
class NextOutgoingNumberService
{
    public const FIELD = 'next_number';

    public function __construct(
        private readonly DocumentSequenceRepository $sequences,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{year: int, next: int} the number the next study will get, unless it is changed first */
    public function current(): array
    {
        $year = BusinessTime::year();

        return ['year' => $year, 'next' => $this->sequences->lastNumber(OutgoingNumberService::SEQUENCE, $year) + 1];
    }

    public function set(int $number): void
    {
        $year = BusinessTime::year();
        $name = OutgoingNumberService::SEQUENCE;

        DB::transaction(function () use ($number, $year, $name): void {
            $this->sequences->ensureExists($name, $year);
            $last = $this->sequences->lockLastNumber($name, $year);

            $this->assertAllowed($number, $last, $this->sequences->maxOutgoingNumber($year));
            $this->sequences->setLastNumber($name, $year, $number - 1);

            $this->audit->updated(
                AuditLogName::Settings,
                $this->sequences->row($name, $year),
                ['next_outgoing_number' => $last + 1],
                ['next_outgoing_number' => $number],
            );
        });
    }

    private function assertAllowed(int $number, int $last, int $maxUsed): void
    {
        if ($number <= $last) {
            throw ValidationException::withMessages([self::FIELD => __('letter_settings.next_number.not_above_last', ['next' => $last + 1])]);
        }

        if ($number <= $maxUsed) {
            throw ValidationException::withMessages([self::FIELD => __('letter_settings.next_number.not_above_used', ['max' => $maxUsed])]);
        }
    }
}
