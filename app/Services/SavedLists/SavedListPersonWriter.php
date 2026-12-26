<?php

namespace App\Services\SavedLists;

use App\Enums\PersonSource;
use App\Models\Person;
use App\Models\SavedListRow;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\PersonService;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * The one way a list adds to the registry: a new person through PersonService, one writer at a time. Nobody who is
 * already there is changed.
 */
class SavedListPersonWriter
{
    private const LOCK = 'saved-lists:write';

    /** Longer than the longest request, so a running save never loses its lock. */
    private const LOCK_SECONDS = 660;

    public function __construct(
        private readonly PersonService $people,
        private readonly SavedListRepository $lists,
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
     * @param  bool  $withId  false: the ID of the file is somebody's, so the person is added without one
     *
     * @throws ValidationException when the person form would refuse the person
     */
    public function add(SheetRow|SavedListRow $row, ?int $governorateId, ?int $orgTaskId, bool $withId): Person
    {
        [$phone, $id] = $row instanceof SheetRow
            ? [$row->phoneText, $row->id ?? $row->idText]
            : [$row->phone_text, $row->national_id ?? $row->national_id_text];
        [$primary, $secondary] = array_pad(PhoneNormalizer::extract($phone), 2, null);

        return $this->people->createFromEntry([
            'full_name' => $row->name,
            'phone_primary' => $primary,
            'phone_secondary' => $secondary,
            'governorate_id' => $governorateId,
            'org_task_id' => $orgTaskId,
        ], NationalId::inspect($withId ? $id : null), ['source' => PersonSource::Import->value]);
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
