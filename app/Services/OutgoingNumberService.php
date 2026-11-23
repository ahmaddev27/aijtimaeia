<?php

namespace App\Services;

use App\Repositories\Contracts\DocumentSequenceRepository;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Hands out the yearly outgoing number of a case-study letter (DATA_MODEL 3.9).
 *
 * It must run inside the save transaction, as its very last step, so the row lock is held only for the insert
 * that follows. If the save fails the transaction rolls back and the number goes back with it, so there are no gaps.
 * last_number never decreases: a soft-deleted study keeps its number and the next study gets a larger one.
 */
class OutgoingNumberService
{
    public const SEQUENCE = 'case_study_outgoing';

    public function __construct(private readonly DocumentSequenceRepository $sequences) {}

    /** The year is the year of the letter date in the business time zone, not the UTC year. */
    public function next(CarbonInterface $letterMoment): OutgoingNumber
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('رقم الصادر يُحجز داخل transaction الحفظ فقط.');
        }

        $year = BusinessTime::fromUtc($letterMoment)->year;
        $this->sequences->ensureExists(self::SEQUENCE, $year);
        $number = $this->sequences->lockLastNumber(self::SEQUENCE, $year) + 1;
        $this->sequences->setLastNumber(self::SEQUENCE, $year, $number);

        return new OutgoingNumber($number, $year);
    }
}
