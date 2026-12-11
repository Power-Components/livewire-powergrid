<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Exception;
use Livewire\Attributes\Locked;
use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use PowerComponents\Turbine\DataSource\Support\Sql;
use PowerComponents\Turbine\Support\State\StatePersister;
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
            persistFilterBuilder: $persistFilterBuilder
        );

        if (in_array('columns', $this->persist) || $tableItem === 'columns') {
            $state = (array) json_decode($jsonState, true);

            // Stored only when the user reordered, so a later change to the declared order still applies.
            if ($this->columnOrder($this->columns) !== $this->columnOrder($this->declaredColumns())) {
                $state['columnOrder'] = $this->columnOrder($this->columns);
            }

            if ($this->columnWidths !== []) {
                $state['columnWidths'] = $this->columnWidths;
            }

            $jsonState = strval(json_encode($state));
        }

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
        $key = $this->getPersistKeyName();
        $state = $persister->retrieve($key, $this->getPersistDriverConfig(), $this->getPersistDriverStoreConfig());

        if (is_null($state)) {
            return;
        }

        if (in_array('columns', $this->persist) && array_key_exists('columns', $state) && is_array($state['columns'])) {
            $columnsState = $state['columns'];
            $this->columns = array_values(collect($this->columns)->map(function ($column) use ($columnsState) {
                $column = (object) $column;

                /** @var string $field */
                $field = $column->field;

                if (! $column->forceHidden && array_key_exists($field, $columnsState)) {
                    data_set($column, 'hidden', $columnsState[$field]);
                }

                return $column;
            })->all());

            if (isset($state['columnOrder']) && is_array($state['columnOrder'])) {
                $this->reorderColumns($state['columnOrder']);
            }

            if (isset($state['columnWidths']) && is_array($state['columnWidths'])) {
                $this->restoreColumnWidths($state['columnWidths']);
            }
        }

        if (in_array('filters', $this->persist) && isset($state['filters']) && is_array($state['filters'])) {
            /** @var array<string, mixed> $persisted */
            $persisted = $state['filters'];
            $this->filters = $persisted;
            $this->canonicalizeFilters(prune: false);

            if (isset($state['enabledFilters']) && is_array($state['enabledFilters'])) {
                foreach ($state['enabledFilters'] as $pill) {
                    if (! is_array($pill)) {
                        continue;
                    }

                    $field = $pill['field'] ?? null;
                    $label = $pill['label'] ?? null;

                    if (! is_string($field) || $field === '' || ! is_string($label) || $label === '') {
                        continue;
                    }

                    if (isset($this->filters[$field]) && is_array($this->filters[$field])) {
                        $this->filters[$field]['label'] ??= $label;
                    }
                }
            }
        }

        if (($persistFilterBuilder || in_array('filters', $this->persist))
            && array_key_exists('filterBuilder', $state)
            && is_array($state['filterBuilder'])) {
            /** @var array<string, mixed> $restoredFilterBuilder */
            $restoredFilterBuilder = $state['filterBuilder'];
            $this->filterBuilder = $restoredFilterBuilder;
        }

        if (in_array('sorting', $this->persist) && array_key_exists('sortField', $state)) {
            $sortField = $state['sortField'] ?? '';
            if (is_string($sortField)) {
                $this->sortField = $sortField;
            }

            $sortDirection = $state['sortDirection'] ?? null;
            $this->sortDirection = Sql::sanitizeSortDirection(is_string($sortDirection) ? $sortDirection : null);

            $sortArray = $state['sortArray'] ?? [];
            if (is_array($sortArray)) {
                /** @var array<string, string> $sortArray */
                $this->sortArray = $sortArray;
            }

            $multiSort = $state['multiSort'] ?? false;
            if (is_bool($multiSort)) {
                $this->multiSort = $multiSort;
            }
        }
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
    private function getPersistKeyName(): string
    {
        $key = ! empty($this->persistPrefix)
            ? 'pg7:'.$this->persistPrefix.'-'.$this->tableName
            : 'pg7:'.$this->tableName;

        // Cookies and session are already per browser; the cache store is shared by every user.
        if ($this->getPersistDriverConfig() === 'cache') {
            $key .= '-u'.(auth()->id() ?? session()->getId());
        }

        return $key;
    }
}
