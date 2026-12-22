<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use Illuminate\Database\Eloquent\{Builder as EloquentBuilder, Model};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\AbstractPaginator;
use Livewire\Attributes\Locked;
use PowerComponents\Turbine\Components\Rules\RuleManager;
use PowerComponents\Turbine\DataSource\ProcessDataSource;
use PowerComponents\Turbine\Export\ExportEngine;
use PowerComponents\Turbine\Support\Actions\ActionsResolver;
use PowerComponents\Turbine\Turbine;
use stdClass;
use Throwable;

trait Checkbox
{
    public bool $checkbox = false;

    public bool $checkboxAll = false;

    /** @var list<string> */
    public array $checkboxValues = [];

    #[Locked]
    public string $checkboxAttribute = 'id';

    /** Every record the current filters and search match is selected, on every page. Read it with allRecordsSelected(). */
    public bool $selectedAllRecords = false;

    /** The filters, search, tab and trash state the selection was made under: a change drops it. */
    #[Locked]
    public string $selectedAllFingerprint = '';

    public function selectAllRecords(): void
    {
        $this->selectedAllRecords = true;
        $this->selectedAllFingerprint = $this->selectionFingerprint();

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
     * The checkbox attribute of every selected record: the ticked rows, or, after "Select all", every
     * record the grid's filters and search match. Prefer selectedRecordsQuery() for large tables.
     *
     * @return list<string>
     */
    public function selectedKeys(): array
    {
        if (! $this->allRecordsSelected()) {
            return $this->checkboxValues;
        }

        $query = $this->selectedRecordsQuery();

        $keys = $query !== null
            ? $query->pluck($this->qualifiedCheckboxAttribute($query))
            : collect((new ExportEngine())->prepareDataset($this, []))->pluck($this->checkboxAttribute);

        return array_values(array_map(fn (mixed $key): string => is_scalar($key) ? (string) $key : '', $keys->all()));
    }

    /**
     * A query for the selected records, unsorted and unpaginated, for bulk actions:
     * `$this->selectedRecordsQuery()?->update([...])`. Null for collection and array datasources.
     *
     * @return EloquentBuilder<Model>|QueryBuilder|null
     */
    public function selectedRecordsQuery(): EloquentBuilder|QueryBuilder|null
    {
        $datasource = ProcessDataSource::make($this)->resolveDatasource();

        if ($datasource instanceof Relation) {
            $datasource = $datasource->getQuery();
        }

        if (! $datasource instanceof EloquentBuilder && ! $datasource instanceof QueryBuilder) {
            return null;
        }

        // The rows the grid can show: tab and scopes, then filters and search, then trash state.
        /** @var EloquentBuilder<Model>|QueryBuilder $query */
        $query = Turbine::applySoftDeletes($this, Turbine::applyFilters($this, $this->transformQuery($datasource)));

        if (! $this->allRecordsSelected()) {
            $query->whereIn($this->qualifiedCheckboxAttribute($query), $this->checkboxValues);
        }

        return $query;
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
        return md5(serialize([$this->search, $this->filters, $this->filterOperators, $this->activeTab, $this->softDeletes]));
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

    /** @return list<string> */
    public function checkedValues(): array
    {
        return $this->checkboxValues;
    }
}
