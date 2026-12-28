<?php

namespace App\Services\Governorate;

use App\Models\MemberRequest;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Freezes what a letter lists about each request at the moment of sending: the names, id numbers, phones, regions and
 * a short summary, and the amount the governorate proposed with its currency (#373; letters sent before it have no such
 * keys and keep showing and printing as they were). The letter keeps these rows, so a later change to the person never
 * changes a reprint.
 */
final class LetterSnapshotBuilder
{
    private const SUMMARY_LENGTH = 160;

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @param  Collection<int, MemberRequest>  $requests  with their person loaded
     * @param  array<int, array{amount: string, currency: string}>  $proposals  request id => the proposed amount; empty for none
     * @return list<array{request_id: int, name: string, national_id: string, phone: string, region: string, summary: string, proposed_amount?: string, proposed_currency?: string}>
     */
    public function rows(Collection $requests, array $proposals = []): array
    {
        $regions = $this->lookups->regions();

        return $requests->map(fn (MemberRequest $request): array => [
            'request_id' => (int) $request->getKey(),
            'name' => $request->full_name,
            'national_id' => (string) ($request->person->national_id ?? $request->person?->national_id_raw),
            'phone' => (string) ($request->phone_primary ?? ''),
            'region' => $this->regionName($regions, $request->person?->region_id),
            'summary' => $this->summary($request),
            ...$this->proposal($proposals[(int) $request->getKey()] ?? null),
        ])->values()->all();
    }

    /**
     * @param  array{amount: string, currency: string}|null  $proposal
     * @return array{proposed_amount?: string, proposed_currency?: string}
     */
    private function proposal(?array $proposal): array
    {
        return $proposal === null ? [] : ['proposed_amount' => $proposal['amount'], 'proposed_currency' => $proposal['currency']];
    }

    /** @param array<int, array{0: string, 1: int}> $regions */
    private function regionName(array $regions, ?int $regionId): string
    {
        return $regionId === null ? '' : ($regions[$regionId][0] ?? '');
    }

    private function summary(MemberRequest $request): string
    {
        $parts = [
            __('governorate_letters.pdf.summary.family_size', ['count' => $request->family_size]),
            __('governorate_letters.pdf.summary.housing', ['type' => $request->housing_type->label()]),
            __('governorate_letters.pdf.summary.case', ['text' => trim((string) $request->case_description)]),
        ];

        return Str::limit(implode(' - ', $parts), self::SUMMARY_LENGTH);
    }
}
