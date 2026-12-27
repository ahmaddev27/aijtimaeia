<?php

namespace App\Services\SavedLists;

use App\Enums\PersonSource;
use App\Models\Person;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\PersonService;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** The one way a list adds to the registry: a new person through PersonService, one writer at a time. */
class SavedListPersonWriter
{
    private const LOCK = 'saved-lists:write';

    /** Longer than the longest request, so a running save never loses its lock. */
    private const LOCK_SECONDS = 660;

    public function __construct(
        private readonly PersonService $people,
        private readonly SavedListRepository $lists,
        private readonly CaseImportLookups $lookups,
    ) {}

    /**
     * Two writers would not see each other's new people and could add one name twice. Nobody waits for the lock.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     *
     * @throws ValidationException on `$errorField` while another write runs
     */
    public function exclusively(string $errorField, Closure $write): mixed
    {
        $lock = Cache::lock(self::LOCK, self::LOCK_SECONDS);
        $lock->get() || throw ValidationException::withMessages([$errorField => __('saved_lists.errors.busy')]);

        try {
            return $write();
        } finally {
            $lock->release();
        }
    }

    /**
     * The person of a row with everything the file says that the system knows; what it does not know stays empty and
     * shows as a difference.
     *
     * @param  bool  $withId  false: the ID of the file is somebody's, so the person is added without one
     *
     * @throws ValidationException when the person form would refuse the person
     */
    public function add(SheetRow $row, ?int $orgTaskId, bool $withId): Person
    {
        $phones = PhoneNormalizer::extract($row->phoneText);
        $second = PhoneNormalizer::extract($row->phoneSecondaryText)[0] ?? $phones[1] ?? null;
        $units = $this->lookups->resolve($row->governorateText, $row->sectorText, $row->regionText);

        return $this->people->createFromEntry([
            'full_name' => $row->name,
            'phone_primary' => $phones[0] ?? null,
            'phone_secondary' => $second,
            'governorate_id' => $units['governorate_id'],
            'sector_id' => $units['sector_id'],
            'region_id' => $units['region_id'],
            'org_task_id' => $orgTaskId,
            'gender' => CaseImportConverter::gender($row->genderText)->value,
        ], NationalId::inspect($withId ? ($row->id ?? $row->idText) : null), ['source' => PersonSource::Import->value]);
    }

    /**
     * The tasks the file names that the system already has; none is created.
     *
     * @param  list<string|null>  $texts
     * @return array<string, int> the text as given => the task id
     */
    public function orgTaskIds(array $texts): array
    {
        $keys = [];
        foreach ($texts as $text) {
            $key = ArabicNormalizer::forSearch($text);
            if ($key !== '') {
                $keys[(string) $text] = $key;
            }
        }

        $ids = $this->lists->orgTaskIds(array_values(array_unique($keys)));

        return array_filter(array_map(fn (string $key): ?int => $ids[$key] ?? null, $keys));
    }
}
