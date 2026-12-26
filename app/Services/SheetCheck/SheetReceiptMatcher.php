<?php

namespace App\Services\SheetCheck;

use App\Enums\Currency;
use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckStatus;
use App\Support\DecimalAmount;

/** Does the sheet say the same amount and day as the recorded payments? Only said, never a change of status. */
final class SheetReceiptMatcher
{
    public function check(SheetDraftEntity $draft): void
    {
        if ($draft->status !== SheetCheckStatus::Received || $draft->person === null) {
            return;
        }

        $row = $draft->row;
        $receipts = $draft->person->receipts;
        if ($row->amount !== null && ! $this->amountFound($row->amount, $row->currency, $receipts)) {
            $currency = Currency::tryFrom((string) $row->currency)?->label();
            $draft->note(SheetCheckNote::AmountDiffers, 'المبلغ في الملف: '.trim($row->amount.' '.$currency));
        }

        if ($row->date !== null && ! in_array($row->date, array_column($receipts, 'date'), true)) {
            $draft->note(SheetCheckNote::DateDiffers, 'التاريخ في الملف: '.implode('-', array_reverse(explode('-', $row->date))));
        }
    }

    /**
     * One receipt, or the sum of one currency, equals the amount; in the file's currency when it says one.
     *
     * @param  list<SheetReceipt>  $receipts
     */
    private function amountFound(string $amount, ?string $currency, array $receipts): bool
    {
        if (preg_match('/^\d+(\.\d+)?$/', $amount) !== 1) {
            return false;
        }

        $byCurrency = [];
        foreach ($receipts as $receipt) {
            if ($receipt->amount !== null && ($currency === null || $receipt->currency === $currency)) {
                $byCurrency[(string) $receipt->currency][] = $receipt->amount;
            }
        }

        $wanted = DecimalAmount::toCents($amount);
        foreach ($byCurrency as $amounts) {
            foreach ([...$amounts, DecimalAmount::sum($amounts)] as $found) {
                if (DecimalAmount::toCents($found) === $wanted) {
                    return true;
                }
            }
        }

        return false;
    }
}
