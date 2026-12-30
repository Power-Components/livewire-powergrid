<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use Illuminate\Database\Eloquent\{Builder as EloquentBuilder, Model};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\{Builder as QueryBuilder, Expression};
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\{Collection, Str};
use Livewire\Attributes\Locked;
use PowerComponents\LivewirePowerGrid\Support\Actions\ResolvedActionRule;
use PowerComponents\Turbine\Components\Rules\RuleManager;
use PowerComponents\Turbine\DataSource\ProcessDataSource;
use PowerComponents\Turbine\DataSource\Support\Sql;
use PowerComponents\Turbine\Export\ExportEngine;
use PowerComponents\Turbine\Support\Actions\ActionsResolver;
use PowerComponents\Turbine\Turbine;
use stdClass;
use Throwable;

trait Checkbox
{
    public bool $checkbox = false;

    public bool $checkboxAll = false;

    /**
     * The ticked rows of the pages visited so far. After "Select all" it does not hold every record:
     * bulk actions must read selectedKeys() or selectedRecordsQuery() instead.
     *
     * @var list<string>
     */
    public array $checkboxValues = [];

    #[Locked]
    public string $checkboxAttribute = 'id';

    /** Every record the current filters and search match is selected, on every page. Read it with allRecordsSelected(). */
    public bool $selectedAllRecords = false;

    /** The filters, search, tab and trash state the selection was made under: a change drops it. */
    #[Locked]
    public string $selectedAllFingerprint = '';

    /** How many records "Select all" took, without the ones a checkbox rule blocks. */
    #[Locked]
    public int $selectedAllCount = 0;

    public function selectAllRecords(): void
    {
        $this->selectedAllRecords = true;
        $this->selectedAllFingerprint = $this->selectionFingerprint();

        $query = $this->selectedRecordsQuery();
        $this->selectedAllCount = $query !== null
            ? ($query instanceof EloquentBuilder ? $query->toBase() : $query)->getCountForPagination()
            : count($this->selectedKeys());

        $this->renderGridPartials();
    }

    public function clearSelection(): void
    {
        $this->selectedAllRecords = false;
        $this->selectedAllFingerprint = '';
        $this->checkboxAll = false;
        $this->checkboxValues = [];

        $this->dispatch('pgBulkActions::clear', $this->tableName);

        $this->renderGridPartials();
    }

    public function allRecordsSelected(): bool
    {
        if ($this->selectedAllRecords && $this->selectedAllFingerprint !== $this->selectionFingerprint()) {
            $this->selectedAllRecords = false;
            $this->selectedAllFingerprint = '';
        }

        return $this->selectedAllRecords;
    }

    /**
     * The checkbox attribute of every selected record: the ticked rows the grid's filters and search still
     * match, or, after "Select all", every record they match, except rows whose checkbox a rule hides or
     * disables. The same records as selectedRecordsQuery(), which is better for large tables.
     *
     * @return list<string>
     */
    public function selectedKeys(): array
    {
        if (! $this->allRecordsSelected()) {
            return $this->tickedKeysStillMatching();
        }

        $query = $this->selectedRecordsQuery();

        $keys = $query !== null
            ? $query->pluck($this->qualifiedCheckboxAttribute($query))
            : collect((new ExportEngine())->prepareDataset($this, []))->pluck($this->checkboxAttribute)->diff($this->blockedSelectionKeys());

        return array_values(array_map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $keys->all()));
    }

    /** @return list<string> */
    private function tickedKeysStillMatching(): array
    {
        if ($this->checkboxValues === []) {
            return [];
        }

        $query = $this->selectedRecordsQuery();

        $matching = $query !== null
            ? $query->pluck($this->qualifiedCheckboxAttribute($query))
            : collect((new ExportEngine())->prepareDataset($this, []))->pluck($this->checkboxAttribute)->diff($this->blockedSelectionKeys());

        $matchingKeys = array_map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $matching->all());

        return array_values(array_intersect($this->checkboxValues, $matchingKeys));
    }

    /**
     * A query for the selected records, unsorted and unpaginated, for bulk actions:
     * `$this->selectedRecordsQuery()?->update([...])`. With checkbox rules, "Select all" reads every
     * matching record to evaluate them. Null for collection and array datasources.
     *
     * @return EloquentBuilder<Model>|QueryBuilder|null
     */
    public function selectedRecordsQuery(): EloquentBuilder|QueryBuilder|null
    {
        $query = $this->matchingRecordsQuery();

        if ($query === null) {
            return null;
        }

        $attribute = $this->qualifiedCheckboxAttribute($query);

        if (! $this->allRecordsSelected()) {
            $base = Sql::baseQuery($query);

            // In a subquery, SQLite gives the result of min(id) no type, and 6 is not equal to '6'.
            $column = ! is_string($base->from) && $base->getGrammar() instanceof SQLiteGrammar
                ? new Expression('cast('.$base->getGrammar()->wrap($attribute).' as text)') // @phpstan-ignore argument.type
                : $attribute;

            $query->whereIn($column, $this->checkboxValues);

            $blockedTicked = $this->blockedKeysOf($query);

            if (array_filter($blockedTicked, is_string(...)) !== []) {
                $query->whereNotIn($attribute, $blockedTicked);
            } elseif ($blockedTicked !== []) {
                /** @var Collection<int, mixed> $blockedKeys */
                $blockedKeys = collect($blockedTicked);
                ($query instanceof EloquentBuilder ? $query->getQuery() : $query)->whereIntegerNotInRaw($attribute, $blockedKeys);
            }

            return $this->withoutHaving($query, $attribute);
        }

        $blocked = $this->blockedKeysOf($query);

        if (array_filter($blocked, is_string(...)) !== []) {
            return $this->withoutHaving($query->whereNotIn($attribute, $blocked), $attribute);
        }

        /** @var Collection<int, mixed> $keys */
        $keys = collect($blocked);

        // Integers are inlined: databases cap the number of bound parameters.
        ($query instanceof EloquentBuilder ? $query->getQuery() : $query)->whereIntegerNotInRaw($attribute, $keys);

        return $this->withoutHaving($query, $attribute);
    }

    /**
     * Laravel ignores HAVING in an update or a delete, which would then reach rows it hides. The rows it
     * keeps are read first and the query names them by key instead.
     *
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     * @return EloquentBuilder<Model>|QueryBuilder
     */
    private function withoutHaving(EloquentBuilder|QueryBuilder $query, string $attribute): EloquentBuilder|QueryBuilder
    {
        if (! ($query instanceof EloquentBuilder ? $query->toBase() : $query)->havings) {
            return $query;
        }

        $keys = $query->pluck($attribute);

        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        $base->havings = null;
        $base->setBindings([], 'having');

        // Integers are inlined, as above.
        $keys->every(fn (mixed $key): bool => is_int($key))
            ? $base->whereIntegerInRaw($attribute, $keys)
            : $base->whereIn($attribute, $keys);

        return $query;
    }

    /**
     * Keys of the matching records that "Select all" leaves out: a rule hides or disables their checkbox.
     *
     * @return list<int|string>
     */
    public function blockedSelectionKeys(): array
    {
        $query = $this->matchingRecordsQuery();

        if ($query !== null) {
            return $this->blockedKeysOf($query);
        }

        $resolver = new ActionsResolver($this);

        /** @var list<int|string> $keys */
        $keys = collect((new ExportEngine())->prepareDataset($this, []))
            ->reject(fn (mixed $row): bool => $resolver->isRowSelectable($row, RuleManager::TYPE_CHECKBOX))
            ->pluck($this->checkboxAttribute)
            ->values()
            ->all();

        return $keys;
    }

    /**
     * The rows the grid can show, unsorted and unpaginated.
     *
     * @return EloquentBuilder<Model>|QueryBuilder|null
     */
    private function matchingRecordsQuery(): EloquentBuilder|QueryBuilder|null
    {
        $datasource = ProcessDataSource::make($this)->resolveDatasource();

        if ($datasource instanceof Relation) {
            $datasource = $datasource->getQuery();
        }

        if (! $datasource instanceof EloquentBuilder && ! $datasource instanceof QueryBuilder) {
            return null;
        }

        // Same steps as the rows on the screen.
        /** @var EloquentBuilder<Model>|QueryBuilder $query */
        $query = Turbine::applyTransformQuery($this, Turbine::applyColumnRawQueries($this, Turbine::applySoftDeletes($this, Turbine::applyFilters($this, $datasource))));

        $query->reorder();

        $groups = array_map(
            fn (mixed $group): string => is_string($group) ? Str::afterLast($group, '.') : '',
            Sql::baseQuery($query)->groups ?? [],
        );

        // With a key such as min(id), a condition on it would pick rows inside each group instead of groups.
        if ($groups !== [] && ! in_array(Str::afterLast($this->checkboxAttribute, '.'), $groups, true)) {
            /** @var EloquentBuilder<Model>|QueryBuilder $query */
            $query = Sql::asTable($query);
        }

        return $query;
    }

    /**
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     * @return list<int|string>
     */
    private function blockedKeysOf(EloquentBuilder|QueryBuilder $query): array
    {
        if (! method_exists($this, 'actionRules')) {
            return [];
        }

        $blocked = [];

        foreach ((clone $query)->orderBy($this->qualifiedCheckboxAttribute($query))->lazy() as $row) {
            $isBlocked = false;

            // Not prepareActionRulesForRows(): it would write one cache entry per record. As there, the last rule wins.
            foreach ((array) $this->actionRules($row) as $rule) {
                if (data_get($rule, 'forAction') === RuleManager::TYPE_CHECKBOX && ResolvedActionRule::conditionPasses($rule, $row)) {
                    $isBlocked = data_get($rule, 'rule.hide') || data_get($rule, 'rule.disable');
                }
            }

            $key = data_get($row, $this->checkboxAttribute);

            if ($isBlocked && (is_int($key) || is_string($key))) {
                $blocked[] = $key;
            }
        }

        return $blocked;
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    private function qualifiedCheckboxAttribute(EloquentBuilder|QueryBuilder $query): string
    {
        if (str_contains($this->checkboxAttribute, '.')) {
            return $this->checkboxAttribute;
        }

        $table = $query instanceof EloquentBuilder ? $query->getModel()->getTable() : $query->from;

        return is_string($table) && $table !== '' ? $table.'.'.$this->checkboxAttribute : $this->checkboxAttribute;
    }

    private function selectionFingerprint(): string
    {
        return md5(serialize([$this->search, $this->filters, $this->filterOperators, $this->filterBuilder, $this->activeTab, $this->softDeletes]));
    }

    /**
     * @throws Exception|Throwable
     */
    public function selectCheckboxAll(?bool $checked = null): void
    {
        if ($checked !== null) {
            $this->checkboxAll = $checked;
        }

        if (! $this->checkboxAll) {
            $this->checkboxValues = [];

            $this->dispatch('pgBulkActions::clear', $this->tableName);

            return;
        }

        /** @var AbstractPaginator<int, mixed> $records */
        $records = $this->records();

        if ($records->isEmpty()) {
            return;
        }

        $actionsResolver = new ActionsResolver($this);

        /** @phpstan-ignore-next-line  */
        collect($records->items())->each(function (array|Model|stdClass $model) use ($actionsResolver) {
            $value = data_get($model, $this->checkboxAttribute);

            if (! $actionsResolver->isRowSelectable($model, RuleManager::TYPE_CHECKBOX)) {
                return;
            }

            if (! is_string($value) && ! is_numeric($value) && ! is_bool($value) && ! is_null($value)) {
                return;
            }

            $stringValue = (string) $value;

            if (! in_array($stringValue, $this->checkboxValues)) {
                $this->checkboxValues[] = $stringValue;

                $this->dispatch('pgBulkActions::addMore', [
                    'value' => $stringValue,
                    'tableName' => $this->tableName,
                ]);
            }
        });
    }

    public function showCheckBox(string $attribute = 'id'): self
    {
        $this->checkbox = true;
        $this->checkboxAttribute = $attribute;

        return $this;
    }

    /** @return list<string> the ticked rows only; see selectedKeys() for "Select all" */
    public function checkedValues(): array
    {
        return $this->checkboxValues;
    }
}
