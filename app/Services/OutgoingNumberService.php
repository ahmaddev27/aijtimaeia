<?php

namespace App\Services;

use App\Repositories\Contracts\DocumentSequenceRepository;
use App\Support\BusinessTime;
use App\Support\OutgoingNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Hands out the yearly outgoing number of a case-study letter, and of the external-cases letters and batches, each in its own series (DATA_MODEL 3.9).
 *
 * It must run inside the save transaction, as its very last step, so the row lock is held only for the insert
 * that follows. If the save fails the transaction rolls back and the number goes back with it, so there are no gaps.
 * last_number never decreases: a soft-deleted study keeps its number and the next study gets a larger one.
 */
class OutgoingNumberService
{
    public const SEQUENCE = 'case_study_outgoing';

    /** The external-cases section counts on its own, so its numbers never move the case-study series. */
    public const EXTERNAL_CASE_SEQUENCE = 'external_case_outgoing';

    /** The batch (كشف) number of the external-cases section. */
    public const EXTERNAL_BATCH_SEQUENCE = 'external_case_batch';

    private const SEQUENCES = [self::SEQUENCE, self::EXTERNAL_CASE_SEQUENCE, self::EXTERNAL_BATCH_SEQUENCE];

    /** Each governorate counts its own letters to the committee: `governorate_letter_{id}` (#255). */
    private const GOVERNORATE_LETTER_PATTERN = '/^governorate_letter_[1-9][0-9]{0,4}$/';

    public function __construct(private readonly DocumentSequenceRepository $sequences) {}

    /** The series of one governorate's letters to the committee. */
    public static function governorateLetterSequence(int $governorateId): string
    {
        return 'governorate_letter_'.$governorateId;
    }

    /**
     * The year is the year of the letter date in the business time zone, not the UTC year.
     * `$sequence` names the series (one of the constants above); the default is the case-study series.
     */
    public function next(CarbonInterface $letterMoment, string $sequence = self::SEQUENCE): OutgoingNumber
    {
        return $this->nextBlock($letterMoment, 1, $sequence)[0];
    }

    /**
     * `$count` consecutive numbers of one year under a single row lock, for an import that makes many studies at once
     * (issue #253). The counter moves once, by `$count`, so the block has no gap and no other writer can enter it.
     *
     * @return list<OutgoingNumber> in ascending order
     */
    public function nextBlock(CarbonInterface $letterMoment, int $count, string $sequence = self::SEQUENCE): array
    {
        if (! in_array($sequence, self::SEQUENCES, true) && preg_match(self::GOVERNORATE_LETTER_PATTERN, $sequence) !== 1) {
            throw new InvalidArgumentException('اسم تسلسل غير معروف.');
        }

        if ($count < 1) {
            throw new InvalidArgumentException('عدد الأرقام المحجوزة يجب أن يكون واحداً على الأقل.');
        }

        if (DB::transactionLevel() < 1) {
            throw new LogicException('رقم الصادر يُحجز داخل transaction الحفظ فقط.');
        }

        $year = BusinessTime::fromUtc($letterMoment)->year;
        $this->sequences->ensureExists($sequence, $year);
        $last = $this->sequences->lockLastNumber($sequence, $year);
        $this->sequences->setLastNumber($sequence, $year, $last + $count);

        return array_map(fn (int $offset): OutgoingNumber => new OutgoingNumber($last + 1 + $offset, $year), range(0, $count - 1));
    }
}
