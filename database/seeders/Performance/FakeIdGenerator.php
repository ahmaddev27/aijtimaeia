<?php

namespace Database\Seeders\Performance;

use App\Support\NationalId;
use Faker\Generator;

/**
 * Seeded fake national ids. Unlike the tests' FakeNationalId (random_int) this is reproducible, so a fixed seed
 * always yields the same registry. Validity is decided by the real NationalId checksum, never reimplemented.
 */
final class FakeIdGenerator
{
    /** @var array<string, true> */
    private array $used = [];

    public function __construct(private readonly Generator $faker) {}

    public function valid(): string
    {
        return $this->unique(true);
    }

    public function invalidChecksum(): string
    {
        return $this->unique(false);
    }

    /** Fails the format check: fewer than nine digits. */
    public function invalidFormat(): string
    {
        return (string) $this->faker->numberBetween(1_000_000, 99_999_999);
    }

    private function unique(bool $validChecksum): string
    {
        do {
            $id = str_pad((string) $this->faker->numberBetween(0, 999_999_999), 9, '0', STR_PAD_LEFT);
        } while (
            isset($this->used[$id])
            || NationalId::hasValidChecksum($id) !== $validChecksum
            || count_chars($id, 3) === $id[0]
        );
        $this->used[$id] = true;

        return $id;
    }
}
