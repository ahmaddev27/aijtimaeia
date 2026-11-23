<?php

namespace App\Services\Import;

use App\Enums\IdStatus;
use App\Enums\RoleSource;

/**
 * The slice of a person the merge needs, kept in memory for the whole run (docs/DATA_MODEL.md 6.5).
 *
 * `ref` never changes and keys the in-memory sets; `id` is negative until the writer has inserted the person.
 * `owners` packs, two bits per field, which source supplied each value (3 = unknown), for the review rows.
 */
final class PersonState
{
    public const NAME = 0;

    public const GOVERNORATE = 1;

    public const SECTOR = 2;

    public const REGION = 3;

    public const PHONE_PRIMARY = 4;

    public const PHONE_SECONDARY = 5;

    public const GENDER = 6;

    private const UNKNOWN_OWNER = 3;

    private const ALL_UNKNOWN = 0b11_11_11_11_11_11_11;

    public bool $restored = false;

    public int $owners = self::ALL_UNKNOWN;

    public function __construct(
        public readonly int $ref,
        public int $id,
        public ?string $nationalId,
        public ?string $nationalIdRaw,
        public IdStatus $idStatus,
        public string $fullName,
        public ?string $gender = null,
        public ?string $phonePrimary = null,
        public ?string $phoneSecondary = null,
        public ?int $governorateId = null,
        public ?int $sectorId = null,
        public ?int $regionId = null,
        public ?int $orgTaskId = null,
        public bool $isVerified = false,
        public bool $isLeadership = false,
        public bool $inAllowance = false,
        public bool $deleted = false,
        public bool $isNew = false,
    ) {}

    public function ownerOf(int $field): ?RoleSource
    {
        return match (($this->owners >> ($field * 2)) & 0b11) {
            0 => RoleSource::Main,
            1 => RoleSource::Allowance,
            2 => RoleSource::Leadership,
            default => null,
        };
    }

    public function setOwner(int $field, RoleSource $source): void
    {
        $code = match ($source) {
            RoleSource::Main => 0,
            RoleSource::Allowance => 1,
            RoleSource::Leadership => 2,
            default => self::UNKNOWN_OWNER,
        };
        $this->owners = ($this->owners & ~(0b11 << ($field * 2))) | ($code << ($field * 2));
    }

    /** Loaded people: every value is credited to the first source that ever touched the person. */
    public function setOriginForAll(int $sourceCode): void
    {
        $this->owners = 0;

        for ($field = self::NAME; $field <= self::GENDER; $field++) {
            $this->owners |= $sourceCode << ($field * 2);
        }
    }
}
