<?php

namespace App\Services\Import;

/**
 * One alternative spelling by NAME: the governorate it is scoped to (null = global), the alias text and the name of
 * the value it stands for. The keys are normalised once here so the resolver compares plain strings.
 */
final readonly class AliasEntry
{
    public string $scopeKey;

    public string $aliasKey;

    public string $targetKey;

    public function __construct(
        public string $type,
        public ?string $scope,
        public string $alias,
        public string $target,
        public bool $local = false,
    ) {
        $this->scopeKey = $scope === null ? '' : LookupResolver::normalize($scope);
        $this->aliasKey = LookupResolver::normalize($alias);
        $this->targetKey = LookupResolver::normalize($target);
    }
}
