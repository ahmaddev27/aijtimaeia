<?php

namespace App\Services\Martyrs;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MartyrLinkStatus;
use App\Models\Martyr;
use App\Repositories\Contracts\MartyrRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The staff's own create and edit of a record. It never changes `link_status`. */
class MartyrRecordService
{
    public function __construct(
        private readonly MartyrRepository $martyrs,
        private readonly AuditLogger $audit,
    ) {}

    public function create(MartyrFormData $data, ?string $nationalId, int $userId): Martyr
    {
        return $this->guarded(function () use ($data, $nationalId, $userId): Martyr {
            $martyr = $this->martyrs->create([
                ...$data->fields, 'national_id' => $nationalId, 'created_by' => $userId, 'updated_by' => $userId,
            ]);
            $this->martyrs->replaceRelatives($martyr, $data->relativeRows());
            $this->audit->event(AuditLogName::Martyr, AuditEvent::Created, $martyr);

            return $martyr;
        });
    }

    public function update(int $martyrId, MartyrFormData $data, ?string $nationalId, int $userId): Martyr
    {
        return $this->guarded(function () use ($martyrId, $data, $nationalId, $userId): Martyr {
            $martyr = $this->martyrs->lockById($martyrId) ?? throw (new ModelNotFoundException)->setModel(Martyr::class, [$martyrId]);
            $this->ensureNoPendingUpdate($martyr);
            $this->martyrs->update($martyr, [...$data->fields, 'national_id' => $nationalId, 'updated_by' => $userId]);
            $this->martyrs->replaceRelatives($martyr, $data->relativeRows());
            $this->audit->event(AuditLogName::Martyr, AuditEvent::Updated, $martyr);

            return $martyr;
        });
    }

    /** An approval writes every field, so an edit made while an update waits would be lost without notice. */
    private function ensureNoPendingUpdate(Martyr $martyr): void
    {
        if ($martyr->link_status === MartyrLinkStatus::Pending) {
            throw ValidationException::withMessages(['full_name' => (string) __('martyrs.errors.update_pending')]);
        }
    }

    /**
     * Two saves of one national id at once pass validation; the unique index catches the second.
     *
     * @param  callable(): Martyr  $write
     */
    private function guarded(callable $write): Martyr
    {
        try {
            return DB::transaction(fn (): Martyr => $write());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['national_id' => (string) __('martyrs.errors.national_id_taken')]);
        }
    }
}
