<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use Livewire\Attributes\Locked;
use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use PowerComponents\Turbine\Support\State\{PersistedState, StatePersister};
use Psr\SimpleCache\InvalidArgumentException;

/** @codeCoverageIgnore */
trait Persist
{
    /**
     * @var list<string>
     */
    #[Locked]
    public array $persist = ['columns', 'filters', 'sorting'];

    #[Locked]
    public string $persistPrefix = '';

    /**
     * $tableItems: 'filters', 'columns', 'sorting',
     * $prefix: Add prefix to the persist storage key
     */
    /** @param  list<string>  $tableItems */
    public function persist(array $tableItems, string $prefix = ''): PowerGridComponent
    {
        $this->persist = $tableItems;
        $this->persistPrefix = $prefix;

        return $this;
    }

    /**
     * @param  list<string>  $tableItems
     */
    public function withoutPersist(array $tableItems = []): PowerGridComponent
    {
        $this->persist = $tableItems === []
            ? []
            : array_values(array_diff($this->persist, $tableItems));

        return $this;
    }

    /**
     * @throws Exception
     */
    public function persistState(string $tableItem): void
    {
        $persistFilterBuilder = $this->filterBuilderPersists();

        if (empty($this->persist) && ! $persistFilterBuilder) {
            return;
        }

        $persister = new StatePersister();
        $persistColumns = in_array('columns', $this->persist) || $tableItem === 'columns';
        $columnOrder = ($persistColumns && $this->columnOrder($this->columns) !== $this->columnOrder($this->declaredColumns()))
            ? $this->columnOrder($this->columns)
            : [];
        $columnWidths = $persistColumns ? $this->columnWidths : [];

        $jsonState = $persister->serializeState(
            persistItems: $this->persist,
            tableItem: $tableItem,
            columns: $this->columns,
            filters: $this->filters,
            enabledFilters: $this->enabledFilters,
            filterBuilder: $this->filterBuilder,
            sortField: $this->sortField,
            sortDirection: $this->sortDirection,
            sortArray: $this->sortArray,
            multiSort: $this->multiSort,
            persistFilterBuilder: $persistFilterBuilder,
            columnOrder: $columnOrder,
            columnWidths: $columnWidths,
        );

        $key = $this->getPersistKeyName();
        $persister->save($key, $jsonState, $this->getPersistDriverConfig(), $this->getPersistDriverStoreConfig());
    }

    /**
     * @throws Exception|InvalidArgumentException
     */
    private function restoreState(): void
    {
        $persistFilterBuilder = $this->filterBuilderPersists();

        if (empty($this->persist) && ! $persistFilterBuilder) {
            return;
        }

        $persister = new StatePersister();
        $persisted = $persister->retrieveTyped(
            $this->getPersistKeyName(),
            $this->getPersistDriverConfig(),
            $this->getPersistDriverStoreConfig(),
        );

        if ($persisted === null) {
            return;
        }

        $this->restoreColumns($persisted);
        $this->restoreFilters($persisted, $persistFilterBuilder);
        $this->restoreSorting($persisted);
    }

    private function restoreColumns(PersistedState $persisted): void
    {
        if (! in_array('columns', $this->persist) || ! $persisted->hasColumns) {
            return;
        }

        $columnsState = $persisted->columns;
        $this->columns = array_values(collect($this->columns)->map(function ($column) use ($columnsState) {
            $column = (object) $column;

            /** @var string $field */
            $field = $column->field;

            if (! $column->forceHidden && array_key_exists($field, $columnsState)) {
                data_set($column, 'hidden', $columnsState[$field]);
            }

            return $column;
        })->all());

        if ($persisted->columnOrder !== []) {
            $this->reorderColumns($persisted->columnOrder);
        }

        if ($persisted->columnWidths !== []) {
            $this->restoreColumnWidths($persisted->columnWidths);
        }
    }

    private function restoreFilters(PersistedState $persisted, bool $persistFilterBuilder): void
    {
        if (in_array('filters', $this->persist) && $persisted->hasFilters) {
            $this->filters = $persisted->filters;
            $this->canonicalizeFilters(prune: false);

            foreach ($persisted->enabledFilters as $pill) {
                $field = $pill['field'];

                if (isset($this->filters[$field]) && is_array($this->filters[$field])) {
                    $this->filters[$field]['label'] ??= $pill['label'];
                }
            }
        }

        if (($persistFilterBuilder || in_array('filters', $this->persist)) && $persisted->hasFilterBuilder) {
            $this->filterBuilder = $persisted->filterBuilder;
        }
    }

    private function restoreSorting(PersistedState $persisted): void
    {
        if (! in_array('sorting', $this->persist) || ! $persisted->hasSorting) {
            return;
        }

        $this->sortField = $persisted->sortField;
        $this->sortDirection = $persisted->sortDirection;
        $this->sortArray = $persisted->sortArray;
        $this->multiSort = $persisted->multiSort;
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @return list<string>
     */
    private function columnOrder(array $columns): array
    {
        return array_values(array_filter(
            array_map(static fn ($column) => data_get($column, 'field'), $columns),
            static fn ($field) => is_string($field) && $field !== '',
        ));
    }

    /**
     * @throws Exception
     */
    private function getPersistDriverConfig(): string
    {
        /** @var string $persistDriver */
        $persistDriver = config('livewire-powergrid.persist_driver', 'cookies');

        if (! in_array($persistDriver, ['session', 'cache', 'cookies'])) {
            throw new Exception('Invalid persist driver');
        }

        return $persistDriver;
    }

    private function getPersistDriverStoreConfig(): ?string
    {
        /** @var string|null $store */
        $store = config('livewire-powergrid.persist_driver_store');

        return is_string($store) && $store !== '' ? $store : null;
    }

    // Versioned so 6.x and 7.x never read each other's payload (filters shape differs).
    // Cookies and session are already per browser; the cache store is shared by every user.
    private function getPersistKeyName(): string
    {
        return (new StatePersister())->getPersistKeyName(
            tableName: $this->tableName,
            prefix: $this->persistPrefix,
            namespace: 'pg7',
            scopeUser: $this->getPersistDriverConfig() === 'cache',
        );
    }
}
