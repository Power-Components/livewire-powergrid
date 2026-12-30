<?php

namespace PowerComponents\LivewirePowerGrid\DataSource\Processors\Scout\Pipelines;

use Closure;
use Composer\InstalledVersions;
use Laravel\Scout\Builder as ScoutBuilder;
use Laravel\Scout\Engines\{MeilisearchEngine, TypesenseEngine};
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
        $declared = collect($this->component->filters())->map(fn ($filter) => data_get($filter, 'field'))
            // Scout 10 keeps one condition per field.
            ->diff(array_keys($builder->wheres))
            ->all();

        collect($this->component->filters)
            ->each(
                fn (array $filters) => collect($filters)
                    ->filter(fn (mixed $value, string $field) => in_array($field, $declared, true))
                    ->each(fn (string $value, string $field) => $builder->where($field, $this->quoted($builder, $value)))
            );

        return $next($builder);
    }

    /** The value as the filter syntax of the engine expects it. */
    private function quoted(ScoutBuilder $builder, string $value): string
    {
        $engine = method_exists($builder->model, 'searchableUsing') ? $builder->model->searchableUsing() : null;

        if ($engine instanceof TypesenseEngine && ! preg_match('/^[\w.\-]+$/D', $value)) {
            return '`'.str_replace('`', '', $value).'`';
        }

        if ($engine instanceof MeilisearchEngine && ! $this->scoutQuotesMeilisearch()) {
            return addcslashes($value, '"\\');
        }

        return $value;
    }

    private function scoutQuotesMeilisearch(): bool
    {
        $version = (string) InstalledVersions::getVersion('laravel/scout');

        return version_compare($version, '11.8', '>=')
            || (version_compare($version, '10.23.1', '>=') && version_compare($version, '11', '<'));
    }
}
