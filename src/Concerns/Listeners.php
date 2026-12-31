<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Laravel\Scout\Builder as ScoutBuilder;
use Livewire\Attributes\On;
use PowerComponents\LivewirePowerGrid\Components\Rules\{RuleManager, RulesController};
use PowerComponents\LivewirePowerGrid\ProcessDataSource;

/** @codeCoverageIgnore */
trait Listeners
{
    #[On('pg:editable-{tableName}')]
    public function inputTextChanged(string|int $id, string $field, string $value): void
    {
        if (!$this->acceptsUpdate('editable', (string) $id, $field)) {
            return;
        }

        data_set($this, "$field.{$id}", $value);

        $this->onUpdatedEditable($id, $field, $value);

        $this->dispatch('pg:editable-close-' . $id);
    }

    #[On('pg:toggleable-{tableName}')]
    public function toggleableChanged(string $id, string $field, string $value): void
    {
        if (!$this->acceptsUpdate('toggleable', $id, $field)) {
            return;
        }

        $this->onUpdatedToggleable($id, $field, $value);
    }

    #[On('pg:toggleColumn-{tableName}')]
    public function toggleColumn(string $field): void
    {
        foreach ($this->columns as &$column) {
            if (data_get($column, 'field') === $field && !data_get($column, 'forceHidden')) {
                data_set($column, 'hidden', !data_get($column, 'hidden'));

                break;
            }
        }

        $this->persistState('columns');
    }

    #[On('pg:eventRefresh-{tableName}')]
    public function refresh(): void
    {
        if (($this->total > 0) && ($this->totalCurrentPage - 1) === 0) {
            $this->previousPage();

            return;
        }

        if ($this->hasLazyEnabled) {
            $this->additionalCacheKey = uniqid();
        }

        $this->dispatch('$commit')->self();
    }

    /** The same answer that the row gives on the screen: the permission of the column, unless a rule changes it. */
    private function acceptsUpdate(string $type, string $id, string $field): bool
    {
        $column = collect($this->columns())->first(
            fn ($column) => filled(data_get($column, $type))
                && in_array($field, [data_get($column, 'field'), data_get($column, 'dataField')], true)
        );

        if (is_null($column)) {
            return false;
        }

        $dataField = strval(data_get($column, 'dataField')) ?: strval(data_get($column, 'field'));

        if (str_contains($dataField, '.')) {
            return false;
        }

        $row = $this->findRow($id);

        if (is_null($row)) {
            return false;
        }

        [$permission, $rowRule, $fieldRule] = $type === 'toggleable'
            ? ['toggleable.enabled', 'ToggleableVisibility', 'field_hide_toggleable']
            : ['editable.hasPermission', 'EditOnClickVisibility', 'field_hide_editonclick'];

        $accepts = boolval(data_get($column, $permission));

        if (!method_exists($this, 'actionRules')) {
            return $accepts;
        }

        $controller = resolve(RulesController::class);
        $rules      = ['rules' => $controller->execute($this->actionRules($row), (object) $row)];

        /** @var array<int, string> $rowRules */
        $rowRules   = $controller->recoverFromAction($rules, RuleManager::TYPE_ROWS)[$rowRule];
        $visibility = end($rowRules) ?: null;
        $fieldRules = $controller->recoverActionForField($rules, $dataField);

        return match (true) {
            isset($fieldRules[$fieldRule]) => !$fieldRules[$fieldRule],
            is_null($visibility)           => $accepts,
            default                        => $visibility === 'show',
        };
    }

    /** The row of the datasource that has this id. */
    private function findRow(string $id): mixed
    {
        $datasource = $this->freshDatasource();
        $primaryKey = $this->primaryKeyAlias ?? $this->primaryKey;

        /** @var array $fields */
        $fields     = method_exists($this, 'addColumns') ? $this->addColumns()->columns : $this->fields()->fields;
        $resolveKey = $fields[$primaryKey] ?? null;

        $key = fn ($row) => strval(data_get($row, $primaryKey));

        // The id on the screen is the one that the fields of the grid make.
        $keyOnScreen = fn ($row) => is_callable($resolveKey) ? strval($resolveKey((object) $row, 0)) : $key($row);
        $isRow       = fn ($row) => in_array($id, [$key($row), $keyOnScreen($row)], true);

        if (is_null($datasource) || $datasource instanceof Collection) {
            return $datasource?->first($isRow);
        }

        if ($datasource instanceof ScoutBuilder) {
            // Scout 10 keeps one condition per field.
            if (!array_key_exists($this->primaryKey, $datasource->wheres)) {
                $datasource->where($this->primaryKey, $id);
            }

            return $datasource->get()->first($isRow);
        }

        $base   = $datasource instanceof QueryBuilder ? $datasource : $datasource->toBase();
        $column = $this->primaryKey;

        // With a join, more than one table can have a column with this name.
        if (filled($base->joins) && is_string($base->from) && !str_contains($column, '.')) {
            $column = last((array) preg_split('/\s+as\s+/i', $base->from)) . '.' . $column;
        }

        try {
            // In a union, the condition reaches only the first query.
            $row = $datasource->where($column, $id)->get()->first($isRow);

            if (!is_null($row)) {
                return $row;
            }

            $sample = $this->freshDatasource()->first();

            if (is_null($sample) || $key($sample) === $keyOnScreen($sample)) {
                return null;
            }
        } catch (QueryException) {
            // The key is an alias of the query.
        }

        return $this->freshDatasource()->cursor()->first($isRow);
    }

    /** A datasource that can receive conditions without changing the one that the grid renders. */
    private function freshDatasource(): mixed
    {
        $processDataSource = ProcessDataSource::fillData($this);
        $datasource        = $processDataSource->prepareDataSource();

        if ($datasource instanceof EloquentBuilder || $datasource instanceof QueryBuilder || $datasource instanceof ScoutBuilder) {
            $datasource = clone $datasource;
        }

        return $datasource instanceof EloquentBuilder || $datasource instanceof MorphToMany
            ? $processDataSource->applySoftDeletes($datasource, $this->softDeletes)
            : $datasource;
    }
}
