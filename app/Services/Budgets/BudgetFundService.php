<?php

namespace App\Services\Budgets;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\BudgetFund;
use App\Models\User;
use App\Repositories\Contracts\BudgetFundRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The funds of the budget: listed, added and switched on or off. Nothing is deleted, a fund may hold ledger lines. */
class BudgetFundService
{
    public function __construct(
        private readonly BudgetFundRepository $funds,
        private readonly AuditLogger $audit,
    ) {}

    /** @return Collection<int, BudgetFund> */
    public function all(): Collection
    {
        return $this->funds->all();
    }

    /** @return list<array{id: int, name: string, is_active: bool}> */
    public function listing(): array
    {
        return $this->funds->all()->map(fn (BudgetFund $fund): array => ['id' => $fund->id, 'name' => $fund->name, 'is_active' => $fund->is_active])->values()->all();
    }

    public function find(int $id): BudgetFund
    {
        return $this->funds->find($id) ?? throw (new ModelNotFoundException)->setModel(BudgetFund::class, [$id]);
    }

    public function create(User $actor, string $name): BudgetFund
    {
        try {
            return DB::transaction(function () use ($name): BudgetFund {
                $fund = $this->funds->create(['name' => $name, 'sort_order' => $this->funds->nextSortOrder(), 'is_active' => true]);
                $this->audit->created(AuditLogName::Budget, $fund, ['name' => $name, 'sort_order' => $fund->sort_order, 'is_active' => true]);

                return $fund;
            });
        } catch (UniqueConstraintViolationException) {
            // The request's unique rule missed a twin saved a moment earlier: answer like the rule does.
            throw ValidationException::withMessages(['name' => __('budgets.errors.name_taken')]);
        }
    }

    public function setActive(User $actor, int $id, bool $active): BudgetFund
    {
        return DB::transaction(function () use ($id, $active): BudgetFund {
            $fund = $this->find($id);
            $changed = $fund->is_active !== $active;
            $fund = $this->funds->setActive($fund, $active);
            $changed && $this->audit->event(AuditLogName::Budget, $active ? AuditEvent::Activated : AuditEvent::Deactivated, $fund, ['name' => $fund->name]);

            return $fund;
        });
    }
}
