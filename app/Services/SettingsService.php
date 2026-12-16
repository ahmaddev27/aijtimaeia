<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Repositories\Contracts\SettingsRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\LetterSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The `settings` table behind a forever cache (DATA_MODEL 3.10 and 8).
 *
 * `settings:all` never holds the header image: it has its own key and is read only when a PDF is made.
 * Every cache key carries a settings version. A reader takes the version first and the database second, and stores
 * what it read under that version; a write bumps the version after its commit. So a reader that read old values
 * before the commit can only fill the old version's key, which nobody reads any more. A rolled-back write never
 * bumps it. Entries of older versions are not deleted: they expire on their own after STALE_TTL_SECONDS.
 */
class SettingsService
{
    public const RECIPIENT_NAME = 'letter.recipient_name';

    public const RECIPIENT_TITLE = 'letter.recipient_title';

    public const SIGNATORY_NAME = 'letter.signatory_name';

    public const SECOND_SIGNATORY_NAME = 'letter.second_signatory_name';

    public const SECOND_SIGNATORY_TITLE = 'letter.second_signatory_title';

    public const HEADER_MODE = 'letter.header_mode';

    public const HEADER_IMAGE = 'letter.header_image';

    public const PAPER_SIZE = 'letter.paper_size';

    public const MAX_PDF_ROWS = 'export.max_pdf_rows';

    public const CACHE_ALL = 'settings:all';

    public const CACHE_HEADER_IMAGE = 'settings:letter_header_image';

    public const CACHE_HEADER_PRESENT = 'settings:letter_header_present';

    public const CACHE_VERSION = 'settings:version';

    private const STALE_TTL_SECONDS = 86_400;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * What a key holds when it has no row, so a fresh install behaves as it did before the screen existed.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            self::RECIPIENT_NAME => (string) config('letter.recipient_name'),
            self::RECIPIENT_TITLE => (string) config('letter.recipient_title'),
            self::SIGNATORY_NAME => (string) config('letter.signatory_name'),
            self::SECOND_SIGNATORY_NAME => (string) config('letter.second_signatory_name'),
            self::SECOND_SIGNATORY_TITLE => (string) config('letter.second_signatory_title'),
            self::HEADER_MODE => (string) config('letter.header_mode'),
            self::PAPER_SIZE => strtoupper((string) config('letter.paper')) === 'A5' ? 'A5' : 'A4',
            self::MAX_PDF_ROWS => (int) config('letter.max_pdf_rows'),
        ];
    }

    /** @return array<string, mixed> every setting but the header image, defaults filled in */
    public function all(): array
    {
        $stored = Cache::remember($this->versionedKey(self::CACHE_ALL), self::STALE_TTL_SECONDS, fn (): array => array_map(
            fn (?string $raw): mixed => $this->decode($raw),
            $this->settings->allExcept(self::HEADER_IMAGE),
        ));

        return array_merge(self::defaults(), array_filter($stored, fn (mixed $value): bool => $value !== null));
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function letter(): LetterSettings
    {
        return LetterSettings::fromValues($this->all());
    }

    /** Whether a header image is set, without reading the image: a flag cached under the settings version, so any write drops it. */
    public function hasHeaderImage(): bool
    {
        return Cache::remember($this->versionedKey(self::CACHE_HEADER_PRESENT), self::STALE_TTL_SECONDS, fn (): bool => ($this->settings->value(self::HEADER_IMAGE) ?? '') !== '');
    }

    /** The header image as a data URI, null when none was uploaded. */
    public function headerImage(): ?string
    {
        $image = Cache::remember($this->versionedKey(self::CACHE_HEADER_IMAGE), self::STALE_TTL_SECONDS, fn (): string => $this->settings->value(self::HEADER_IMAGE) ?? '');

        return $image === '' ? null : $image;
    }

    /**
     * Saves the given settings and audits each one that actually changed.
     *
     * @param  array<string, mixed>  $values  setting key => new value
     */
    public function update(array $values, ?int $userId): void
    {
        if (array_diff(array_keys($values), array_keys(self::defaults())) !== []) {
            throw new InvalidArgumentException('مفتاح إعداد غير معروف.');
        }

        DB::transaction(function () use ($values, $userId): void {
            $stored = $this->settings->lockedValuesOf(array_keys($values));

            foreach ($values as $key => $new) {
                $old = $this->decode($stored[$key] ?? null) ?? self::defaults()[$key];

                if ($old === $new) {
                    continue;
                }

                $row = $this->settings->put($key, json_encode($new, JSON_UNESCAPED_UNICODE), $userId);
                $this->audit->updated(AuditLogName::Settings, $row, [$key => $old], [$key => $new]);
            }

            $this->forgetCacheAfterCommit();
        });
    }

    /**
     * Stores a validated data URI and prints it from now on: an uploaded image that no letter shows looks like a
     * failed upload. The audit entry says the image changed, never what it holds.
     */
    public function setHeaderImage(string $dataUri, ?int $userId): void
    {
        DB::transaction(function () use ($dataUri, $userId): void {
            $row = $this->settings->put(self::HEADER_IMAGE, $dataUri, $userId);
            $this->audit->event(AuditLogName::Settings, AuditEvent::Updated, $row, ['key' => self::HEADER_IMAGE, 'action' => 'set']);
            $this->update([self::HEADER_MODE => 'image'], $userId);
            $this->forgetCacheAfterCommit();
        });
    }

    /** Removes the image and falls back to a blank letterhead in the same transaction. */
    public function clearHeaderImage(?int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            if ($this->settings->value(self::HEADER_IMAGE) !== null) {
                $row = $this->settings->put(self::HEADER_IMAGE, null, $userId);
                $this->audit->event(AuditLogName::Settings, AuditEvent::Updated, $row, ['key' => self::HEADER_IMAGE, 'action' => 'removed']);
            }

            $this->update([self::HEADER_MODE => 'blank'], $userId);
            $this->forgetCacheAfterCommit();
        });
    }

    /** The key the current settings version reads and writes; read before the database, never after. */
    public function versionedKey(string $base): string
    {
        Cache::add(self::CACHE_VERSION, 1);

        return $base.':v'.(int) Cache::get(self::CACHE_VERSION, 1);
    }

    private function forgetCacheAfterCommit(): void
    {
        DB::afterCommit(static function (): void {
            Cache::add(self::CACHE_VERSION, 1);
            Cache::increment(self::CACHE_VERSION);
        });
    }

    private function decode(?string $raw): mixed
    {
        return $raw === null ? null : json_decode($raw, true);
    }
}
