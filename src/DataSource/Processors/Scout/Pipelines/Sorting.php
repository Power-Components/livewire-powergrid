<?php

namespace PowerComponents\LivewirePowerGrid\DataSource\Processors\Scout\Pipelines;

use Closure;
use Laravel\Scout\Builder as ScoutBuilder;
use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use ReflectionClass;

final class Sorting
{
    public function __construct(protected PowerGridComponent $component) {}

    public function handle(ScoutBuilder $builder, Closure $next): ScoutBuilder
    {
        if (blank($this->component->sortField)) {
            return $next($builder);
        }

        if ($this->component->multiSort) {
            foreach ($this->component->sortArray as $sortField => $direction) {
                if ($this->isDeclared($sortField)) {
                    $builder->orderBy($sortField, $direction);
                }
            }

            return $next($builder);
        }

        if ($this->isDeclared($this->component->sortField)) {
            $builder->orderBy($this->component->sortField, $this->component->sortDirection);
        }

        return $next($builder);
    }

    /** A field of a column, or a default order of the component. */
    private function isDeclared(string $sortField): bool
    {
        $defaults = (new ReflectionClass($this->component))->getDefaultProperties();

        return $sortField === $defaults['sortField']
            || array_key_exists($sortField, $defaults['sortArray'])
            || collect($this->component->columns())->contains(
                fn ($column) => in_array($sortField, [data_get($column, 'field'), data_get($column, 'dataField')], true)
            );
    }
}
