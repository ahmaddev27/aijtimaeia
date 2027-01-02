<?php

namespace App\Http\Requests\Martyrs;

use App\Models\Martyr;
use App\Repositories\Contracts\MartyrRepository;
use App\Services\Martyrs\MartyrFieldRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/** The staff create and edit forms: only the name is needed, and the national id is theirs to change. */
class SaveMartyrRequest extends MartyrFormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(MartyrRepository $martyrs): array
    {
        $stored = $this->storedRecord($martyrs);

        return [
            ...MartyrFieldRules::rules($this->all(), false, $stored),
            'national_id' => [
                'nullable', 'string', 'max:20', MartyrFieldRules::nationalId([$stored?->national_id]),
                Rule::unique('martyrs', 'national_id')->ignore($stored?->getKey()),
            ],
        ];
    }

    public function nationalId(): ?string
    {
        $id = $this->validated('national_id');

        return filled($id) ? (string) $id : null;
    }

    private function storedRecord(MartyrRepository $martyrs): ?Martyr
    {
        $route = $this->route('martyr');
        $id = $route instanceof Model ? $route->getKey() : $route;

        return $id === null ? null : $martyrs->findWithDetails((int) $id);
    }
}
