<?php

namespace App\Services\Reports;

/**
 * The row shape every persons report hands to its page: id, Arabic name, people, link and children.
 * An id of 0 or an unknown name is the «unspecified» row, which always sorts last and has no link.
 */
class ReportNodes
{
    /**
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    public function make(int $id, ?string $name, array $children, ?string $href): array
    {
        return ['children' => $children] + $this->leaf($id, $name, array_sum(array_column($children, 'total')), $href);
    }

    /** @return array<string, mixed> */
    public function leaf(int $id, ?string $name, int $total, ?string $href): array
    {
        $known = $id !== 0 && $name !== null;

        return [
            'id' => $known ? $id : null,
            'name' => $known ? $name : __('reports_persons.unspecified'),
            'total' => $total,
            'href' => $known ? $href : null,
            'children' => [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<array<string, mixed>>
     */
    public function sorted(array $nodes): array
    {
        usort($nodes, fn (array $a, array $b): int => [$a['id'] === null, $a['name']] <=> [$b['id'] === null, $b['name']]);

        return $nodes;
    }
}
