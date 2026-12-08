<?php

namespace App\Services\Governorate;

use App\Models\MemberRequest;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Freezes what a letter lists about each request at the moment of sending: the names, id numbers, phones, regions and
 * a short summary. The letter keeps these rows, so a later change to the person never changes a reprint.
 */
final class LetterSnapshotBuilder
{
    private const SUMMARY_LENGTH = 160;

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @param  Collection<int, MemberRequest>  $requests  with their person loaded
     * @return list<array{request_id: int, name: string, national_id: string, phone: string, region: string, summary: string}>
     */
    public function rows(Collection $requests): array
    {
        $regions = $this->lookups->regions();

        return $requests->map(fn (MemberRequest $request): array => [
            'request_id' => (int) $request->getKey(),
            'name' => $request->full_name,
            'national_id' => (string) ($request->person?->national_id ?? ''),
            'phone' => (string) ($request->phone_primary ?? ''),
            'region' => $this->regionName($regions, $request->person?->region_id),
            'summary' => $this->summary($request),
        ])->values()->all();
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
