<?php

namespace App\Services\Export;

use Illuminate\Contracts\Container\Container;

/** The registered definitions by key; the list itself is ExportServiceProvider::DEFINITIONS. */
class ExportRegistry
{
    /** @var array<string, ExportDefinition> */
    private array $definitions = [];

    /** @param  list<class-string<ExportDefinition>>  $classes */
    public function __construct(private readonly Container $container, array $classes = [])
    {
        foreach ($classes as $class) {
            $this->add($this->container->make($class));
        }
    }

    public function add(ExportDefinition $definition): void
    {
        $this->definitions[$definition->key()] = $definition;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    public function find(string $key): ?ExportDefinition
    {
        return $this->definitions[$key] ?? null;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->definitions);
    }
}
