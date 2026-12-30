<?php

namespace PowerComponents\LivewirePowerGrid\DataSource\Processors\Scout\Pipelines;

use Closure;
use Laravel\Scout\Builder as ScoutBuilder;
use PowerComponents\LivewirePowerGrid\PowerGridComponent;

final class Search
{
    public function __construct(protected PowerGridComponent $component) {}

    public function handle(ScoutBuilder $builder, Closure $next): ScoutBuilder
    {
        if (blank($this->component->search)) {
            return $next($builder);
        }

        // Engines that compare the text as it is, like `database`, would look for a trailing comma.
        $builder->query = filled($builder->query) ? $this->component->search.','.$builder->query : $this->component->search;

        return $next($builder);
    }
}
