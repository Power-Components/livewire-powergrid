<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Laravel\Scout\Builder as ScoutBuilder;
use Livewire\Attributes\On;
use PowerComponents\LivewirePowerGrid\DataSource\Processors\Database\Pipelines\SoftDeletes;

/** @codeCoverageIgnore */
trait Listeners
{
    #[On('pg:editable-{tableName}')]
    public function inputTextChanged(string|int $id, string $field, string $value): void
    {
        if (! $this->acceptsUpdate('editable', (string) $id, $field)) {
            return;
        }

        data_set($this, "$field.{$id}", $value);

        $this->onUpdatedEditable($id, $field, $value);

        $this->dispatch('pg:editable-close-'.$id);
    }

    #[On('pg:toggleable-{tableName}')]
    public function toggleableChanged(string $id, string $field, string $value): void
    {
        if (! $this->acceptsUpdate('toggleable', $id, $field)) {
            return;
        }

        $this->onUpdatedToggleable($id, $field, $value);
    }

    /**
     * @throws Exception
     */
    #[On('pg:toggleColumn-{tableName}')]
    public function toggleColumn(string $field): void
    {
        foreach ($this->columns as &$column) {
            if (data_get($column, 'field') === $field && ! data_get($column, 'forceHidden')) {
                data_set($column, 'hidden', ! data_get($column, 'hidden'));

                break;
            }
        }

        $this->persistState('columns');
    }

    #[On('pg:eventRefresh-{tableName}')]
    public function refresh(): void
    {
        if (($this->total() > 0) && ($this->totalCurrentPage - 1) === 0) {
            $this->previousPage();

            return;
        }

        if ($this->hasLazyEnabled) {
            $this->additionalCacheKey = uniqid();
        }

        $this->dispatch('$commit')->self();
    }

    /** The same answer the row gives on the screen: the column permission, unless a row rule changes it. */
    private function acceptsUpdate(string $type, string $id, string $field): bool
    {
        $column = collect($this->columns())->first(
            fn ($column) => filled(data_get($column, $type))
                && in_array($field, [data_get($column, 'field'), data_get($column, 'dataField')], true)
        );

        if ($column === null) {
            return false;
        }

        $rule = [];

        if (method_exists($this, 'actionRules')) {
            $row = $this->findRow($id);

            if ($row === null) {
                return false;
            }

            /** @var array $rules */
            $rules = $this->actionRules($row);

            $applied = collect($rules)->last(function ($rule) use ($row) {
                $when = data_get($rule, 'rule.when');

                return is_callable($when) && $when($row);
            });

            $rule = (array) data_get($applied, 'rule');
        }

        $row = (object) ['__powergrid_rules' => [['apply' => true] + $rule]];

        return $type === 'toggleable'
            ? $this->shouldShowToggleable($column, $row)
            : $this->shouldShowEditOnClick($column, $row);
    }

    private function findRow(string $id): mixed
    {
        $datasource = $this->datasource([]);
        $hasKey = fn ($row) => strval(data_get($row, $this->realPrimaryKey())) === $id;

        if (is_iterable($datasource)) {
            return (new Collection($datasource))->first($hasKey);
        }

        $query = $this->transformQuery($datasource);
        $key = $this->primaryKey;

        if (! $query instanceof ScoutBuilder) {
            $query = (new SoftDeletes($this))->handle($query, fn ($query) => $query);
            $base = $query instanceof QueryBuilder ? $query : $query->toBase();

            // With a join, more than one table can have a column with this name.
            if (filled($base->joins) && is_string($base->from) && ! str_contains($key, '.')) {
                $key = last((array) preg_split('/\s+as\s+/i', $base->from)).'.'.$key;
            }
        }

        // Scout 10 keeps one condition per field.
        if (! $query instanceof ScoutBuilder || ! array_key_exists($key, $query->wheres)) {
            $query->where($key, $id);
        }

        // In a union, the condition reaches only the first query.
        return $query->get()->first($hasKey);
    }
}
