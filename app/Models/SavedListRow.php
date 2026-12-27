<?php

namespace App\Models;

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a saved list: what the file wrote, and either the person it is tied to or why it waits.
 *
 * @property int $id
 * @property int $saved_list_id
 * @property int $saved_list_file_id
 * @property int $row_number
 * @property string|null $name
 * @property string $search_name
 * @property string|null $national_id
 * @property string|null $national_id_text
 * @property string|null $phone_text
 * @property string|null $phone_secondary_text
 * @property CarbonInterface|null $event_date
 * @property string|null $event_date_text
 * @property string|null $task_text
 * @property string|null $governorate_text
 * @property string|null $sector_text
 * @property string|null $region_text
 * @property string|null $gender_text
 * @property list<string>|null $cut_fields
 * @property list<string>|null $diff_fields
 * @property int|null $person_id
 * @property SavedListLinkSource|null $link_source
 * @property SavedListWaitReason|null $wait_reason
 */
#[Fillable([
    'saved_list_id', 'saved_list_file_id', 'row_number', 'name', 'search_name', 'national_id', 'national_id_text', 'phone_text',
    'phone_secondary_text', 'event_date', 'event_date_text', 'task_text', 'governorate_text', 'sector_text', 'region_text',
    'gender_text', 'cut_fields', 'diff_fields', 'person_id', 'link_source', 'wait_reason',
])]
class SavedListRow extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'cut_fields' => 'array',
            'diff_fields' => 'array',
            'link_source' => SavedListLinkSource::class,
            'wait_reason' => SavedListWaitReason::class,
        ];
    }

    /** @return BelongsTo<SavedList, $this> */
    public function savedList(): BelongsTo
    {
        return $this->belongsTo(SavedList::class);
    }

    /** @return BelongsTo<SavedListFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(SavedListFile::class, 'saved_list_file_id');
    }

    /**
     * A deleted person keeps the link: the row says so instead of showing nobody.
     *
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class)->withTrashed();
    }
}
