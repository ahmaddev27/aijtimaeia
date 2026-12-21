<?php

namespace Tests\Support;

use App\Models\Governorate;
use App\Support\ArabicNormalizer;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;

/**
 * Builds a small fake council list, runs persons:merge-list on it and decodes the report. The file lives in a temp folder
 * for the length of one test; no real file is ever read.
 */
final class CouncilsListKit
{
    public const HEADER = ['الرقم', 'الإسم رباعي', 'رقم الهوية', 'رقم الجوال', 'مكان النزوح', 'المحافظة'];

    private FakeWorkbookFactory $factory;

    public function __construct()
    {
        $this->factory = new FakeWorkbookFactory;
    }

    public function cleanup(): void
    {
        $this->factory->cleanup();
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  list<string>|null  $header
     */
    public function file(array $rows, ?array $header = null): string
    {
        return $this->factory->write('list-'.bin2hex(random_bytes(4)), ['القائمة' => [$header ?? self::HEADER, ...$rows]]);
    }

    /**
     * One row the way the owner's file holds it: the id and the phone are numbers, so the phone lost its leading zero.
     *
     * @return list<mixed>
     */
    public static function row(int $serial, string $name, string $id, ?string $phone, ?string $address = null, string $governorate = ''): array
    {
        return [$serial, $name, self::number($id), $phone === null ? null : (int) $phone, $address, $governorate];
    }

    /** A number cell, kept as text when it starts with a zero (a fake id may) so the digits stay the same. */
    public static function number(string $digits): int|string
    {
        return $digits[0] === '0' ? $digits : (int) $digits;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{0: int, 1: string, 2: array<string, mixed>} exit code, the printed text and the decoded JSON report
     */
    public function run(string $path, array $options = []): array
    {
        $code = Artisan::call('persons:merge-list', ['file' => $path, '--format' => 'json'] + $options);
        $output = Artisan::output();
        $decoded = json_decode($output, true);

        return [$code, $output, is_array($decoded) ? $decoded : []];
    }

    public static function governorate(string $name): Governorate
    {
        return Governorate::factory()->create(['name' => $name, 'name_normalized' => ArabicNormalizer::forSearch($name)]);
    }
}
