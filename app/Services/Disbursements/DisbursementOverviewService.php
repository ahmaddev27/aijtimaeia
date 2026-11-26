<?php

namespace App\Services\Disbursements;

use App\Repositories\Contracts\DisbursementRepository;
use App\Services\CaseStudies\DisbursementSearchRowPresenter;
use App\Support\BusinessTime;

/** What the approval screen shows before anything is searched: the queue size and the latest disbursements today. */
class DisbursementOverviewService
{
    public const TODAY_LIMIT = 5;

    public function __construct(
        private readonly DisbursementRepository $studies,
        private readonly DisbursementSearchRowPresenter $rows,
    ) {}

    /** @return array{pending: int, today: list<array<string, mixed>>} */
    public function build(): array
    {
        $start = BusinessTime::today();
        $today = $this->studies->disbursedBetween($start->utc(), $start->addDay()->utc(), self::TODAY_LIMIT);

        return [
            'pending' => $this->studies->pendingCount(),
            'today' => $today->map($this->rows->present(...))->values()->all(),
        ];
    }
}
