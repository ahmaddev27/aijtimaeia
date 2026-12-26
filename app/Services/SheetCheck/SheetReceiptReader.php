<?php

namespace App\Services\SheetCheck;

use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Models\User;
use App\Support\BusinessTime;
use App\Support\GovernorateAccess;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use stdClass;

/** The payments among a person's studies and humanitarian cases, as this user may see them. */
final class SheetReceiptReader
{
    /**
     * @param  list<stdClass>  $studies
     * @param  list<stdClass>  $cases  every case of the person, also those the user may not see
     * @return array{receipts: list<SheetReceipt>, hidden: bool} oldest first; hidden = there is a payment this user may not see
     */
    public function of(array $studies, array $cases, User $user): array
    {
        $visible = $this->visible($cases, $user);
        $receipts = [
            ...array_map(fn (stdClass $study): SheetReceipt => $this->receipt(SheetReceipt::STUDY, $study), $this->paid($studies)),
            ...array_map(fn (stdClass $case): SheetReceipt => $this->receipt(SheetReceipt::EXTERNAL, $case), $this->paid($visible)),
        ];
        usort($receipts, fn (SheetReceipt $a, SheetReceipt $b): int => [$a->date, $a->id] <=> [$b->date, $b->id]);

        return ['receipts' => $receipts, 'hidden' => count($this->paid($cases)) > count($this->paid($visible))];
    }

    /**
     * @param  list<stdClass>  $cases
     * @return list<stdClass>
     */
    public function visible(array $cases, User $user): array
    {
        return array_values(array_filter($cases, fn (stdClass $case): bool => $user->can(Permission::ExternalCasesView->value)
            && GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $case->governorate_id)));
    }

    /**
     * @param  list<stdClass>  $records  studies or cases: «disbursed» is the same word for both
     * @return list<stdClass>
     */
    private function paid(array $records): array
    {
        return array_values(array_filter($records, fn (stdClass $record): bool => $record->status === CaseStudyStatus::Disbursed->value));
    }

    private function receipt(string $type, stdClass $record): SheetReceipt
    {
        $paidAt = $record->disbursed_at;

        return new SheetReceipt(
            $type,
            (int) $record->id,
            (new OutgoingNumber((int) $record->outgoing_number, (int) $record->outgoing_year))->display(),
            $paidAt === null ? null : BusinessTime::fromUtc(CarbonImmutable::parse((string) $paidAt, 'UTC'))->toDateString(),
            $record->amount === null ? null : (string) $record->amount,
            $record->currency === null ? null : (string) $record->currency,
        );
    }
}
