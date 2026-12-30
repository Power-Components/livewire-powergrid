<?php

namespace PowerComponents\LivewirePowerGrid\DataSource\Processors\Scout\Pipelines;

use Closure;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\Engines\TypesenseEngine;
use PowerComponents\LivewirePowerGrid\PowerGridComponent;

final class Filters
{
    public function __construct(protected PowerGridComponent $component) {}

    public function handle(ScoutBuilder $builder, Closure $next): ScoutBuilder
    {
        if (empty($this->component->filters)) {
            return $next($builder);
        }

        // Only fields with a declared filter are applied.
        $declared = collect($this->component->filters())->map(fn ($filter) => data_get($filter, 'field'))->all();

        collect($this->component->filters)
            ->each(
                fn (array $filters) => collect($filters)
                    ->filter(fn (mixed $value, string $field) => in_array($field, $declared, true))
                    ->each(fn (string $value, string $field) => $builder->where($field, $this->quoted($builder, $value)))
            );

        return $next($builder);
    }

    /** Typesense expects free text between backticks. */
    private function quoted(ScoutBuilder $builder, string $value): string
    {
        $engine = method_exists($builder->model, 'searchableUsing') ? $builder->model->searchableUsing() : null;

        if (! $engine instanceof TypesenseEngine || preg_match('/^[\w.\-]+$/D', $value)) {
            return $value;
        }

        return '`'.str_replace('`', '', $value).'`';
    }
}
