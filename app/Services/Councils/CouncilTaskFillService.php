<?php

namespace App\Services\Councils;

use App\Enums\AuditLogName;
use App\Enums\LookupType;
use App\Models\Person;
use App\Repositories\Contracts\CouncilMemberRepository;
use App\Repositories\Contracts\LookupRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupService;
use App\Support\CouncilMembership;
use App\Support\DataVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Gives every council member without a task the task «عضو مجلس تنظيمي» (persons:fill-council-task). A person who has a
 * task keeps it. It shares the lock of the import and the list merge, which write the same people.
 */
final class CouncilTaskFillService
{
    private const LOCK = 'persons-import';

    private const CHUNK = 500;

    public function __construct(
        private readonly CouncilMemberRepository $members,
        private readonly LookupRepository $lookups,
        private readonly LookupService $lookupService,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws CouncilsMergeException when an import or a merge is running */
    public function run(bool $apply): CouncilTaskReport
    {
        $lock = Cache::lock(self::LOCK, (int) config('import.lock_seconds'));
        $lock->get() || throw CouncilsMergeException::locked();

        try {
            return $apply ? DB::transaction($this->apply(...)) : $this->preview();
        } finally {
            $lock->release();
        }
    }

    private function preview(): CouncilTaskReport
    {
        $taskId = $this->taskId();

        return new CouncilTaskReport($this->members->countWithoutTask(), $this->members->countWithOtherTask($taskId), $taskId === null, true);
    }

    private function apply(): CouncilTaskReport
    {
        $existing = $this->taskId();
        $otherTask = $this->members->countWithOtherTask($existing);
        $taskId = $existing ?? (int) $this->lookupService->create(LookupType::OrgTask, ['name' => CouncilMembership::TITLE])->getKey();
        $filled = $this->fill($taskId);
        $filled > 0 && DataVersion::bumpAfterCommit();

        return new CouncilTaskReport($filled, $otherTask, $existing === null, false);
    }

    /** Read from the table, not the cached map: this runs inside the transaction that may create the task. */
    private function taskId(): ?int
    {
        $tasks = $this->lookups->options(LookupType::OrgTask)->pluck('name', 'id')->all();

        return CouncilMembership::taskIdIn($tasks);
    }

    private function fill(int $taskId): int
    {
        $filled = 0;
        $afterId = 0;

        while (($people = $this->members->lockWithoutTask($afterId, self::CHUNK))->isNotEmpty()) {
            $ids = array_map(intval(...), $people->modelKeys());
            $this->members->assignTask($ids, $taskId);
            $this->audit->relatedMany(AuditLogName::Person, array_values($people->map(
                fn (Person $person): array => [$person, ['org_task_id' => null], ['org_task_id' => $taskId]],
            )->all()));
            $filled += count($ids);
            $afterId = (int) end($ids);
        }

        return $filled;
    }
}
