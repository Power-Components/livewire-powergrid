<?php

namespace PowerComponents\LivewirePowerGrid\Support;

use Illuminate\Database\Eloquent\{Builder as EloquentBuilder, Model};
use Illuminate\Database\Query\Builder as QueryBuilder;

/** @internal */
final class WhereGroup
{
    /**
     * Turns the conditions of the query into one group. With a loose orWhere() among them, a condition
     * added later would only apply to the last one.
     *
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     */
    public static function wrap(EloquentBuilder|QueryBuilder $query): void
    {
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        $group = $base->forNestedWhere();
        $group->mergeWheres($base->wheres, $base->getRawBindings()['where']);
        $base->wheres = [];
        $base->setBindings([])->addNestedWhereQuery($group);
    }
}
