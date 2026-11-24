<?php

namespace App\Repositories\Eloquent;

use App\Models\DocumentSequence;
use App\Repositories\Contracts\DocumentSequenceRepository;
use Illuminate\Database\Eloquent\Builder;

class EloquentDocumentSequenceRepository implements DocumentSequenceRepository
{
    public function ensureExists(string $name, int $year): void
    {
        // A plain read first: once the row exists, INSERT IGNORE would still take a shared lock on it, and two
        // saves holding that shared lock would deadlock when both ask for the exclusive lock next.
        if ($this->row($name, $year)->exists()) {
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
        return (int) $this->row($name, $year)->lockForUpdate()->value('last_number');
    }

    public function setLastNumber(string $name, int $year, int $lastNumber): void
    {
        $this->row($name, $year)->update(['last_number' => $lastNumber]);
    }

    /** @return Builder<DocumentSequence> */
    private function row(string $name, int $year): Builder
    {
        return DocumentSequence::query()->where('name', $name)->where('year', $year);
    }
}
