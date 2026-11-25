<?php

namespace App\Repositories\Eloquent;

use App\Models\CaseStudy;
use App\Models\DocumentSequence;
use App\Repositories\Contracts\DocumentSequenceRepository;
use Illuminate\Database\Eloquent\Builder;

class EloquentDocumentSequenceRepository implements DocumentSequenceRepository
{
    public function ensureExists(string $name, int $year): void
    {
        // A plain read first: once the row exists, INSERT IGNORE would still take a shared lock on it, and two
        // saves holding that shared lock would deadlock when both ask for the exclusive lock next.
        if ($this->query($name, $year)->exists()) {
            return;
        }

        DocumentSequence::query()->insertOrIgnore([
            'name' => $name,
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function lockLastNumber(string $name, int $year): int
    {
        return (int) $this->query($name, $year)->lockForUpdate()->value('last_number');
    }

    public function setLastNumber(string $name, int $year, int $lastNumber): void
    {
        $this->query($name, $year)->update(['last_number' => $lastNumber]);
    }

    public function lastNumber(string $name, int $year): int
    {
        return (int) $this->query($name, $year)->value('last_number');
    }

    public function row(string $name, int $year): DocumentSequence
    {
        return $this->query($name, $year)->firstOrFail();
    }

    public function maxOutgoingNumber(int $year): int
    {
        return (int) CaseStudy::withTrashed()->where('outgoing_year', $year)->max('outgoing_number');
    }

    /** @return Builder<DocumentSequence> */
    private function query(string $name, int $year): Builder
    {
        return DocumentSequence::query()->where('name', $name)->where('year', $year);
    }
}
