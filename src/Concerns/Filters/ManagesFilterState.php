<?php

namespace PowerComponents\LivewirePowerGrid\Concerns\Filters;

use Exception;
use PowerComponents\LivewirePowerGrid\Plugins\PluginBase;
use PowerComponents\LivewirePowerGrid\Support\{FilterKey, FilterState};
use PowerComponents\Turbine\Components\Filters\FilterManager;
use PowerComponents\Turbine\Turbine;

/**
 * Livewire bridge for filter state, delegating pure state logic to FilterState.
 */
trait ManagesFilterState
{
    use DerivesFilterPills;

    /** @var array{aliases: array<string, string>, types: array<string, string>}|null */
    protected ?array $filterSchemaCache = null;

    protected function filterState(): FilterState
    {
        return new FilterState(
            filters: $this->filters,
            declaredFilters: $this->declaredFilters(),
            filterOperators: $this->filterOperators,
            filterBuilder: $this->filterBuilder,
            columns: $this->columns,
        );
    }

    protected function syncFilterState(FilterState $state): void
    {
        /** @phpstan-ignore assign.propertyType */
        $this->filters = $state->filters;
        $this->filterOperators = $state->filterOperators;
        /** @phpstan-ignore assign.propertyType */
        $this->filterBuilder = $state->filterBuilder;
    }

    /**
     * Write a canonical filter record into `$filters`.
     * Call commitFilters() afterwards (or let Livewire `updated()` do it).
     */
    public function putFilterRecord(string $field, string $type, mixed $value, mixed $op = null, ?string $label = null): void
    {
        $state = $this->filterState();
        $state->putRecord($field, $type, $value, $op, $label);
        $this->syncFilterState($state);
    }

    /**
     * Prune blanks, derive pills, persist, and refresh filter UI.
     *
     * @throws Exception
     */
    public function commitFilters(bool $resetPage = true): void
    {
        $this->canonicalizeFilters();
        $this->draftFilters = FilterKey::encodeDraft($this->bagWithOperators());
        $this->syncFilterPills();

        if ($resetPage) {
            $this->resetPage();
        }

        $this->persistState('filters');

        if ($this->filterPanelLoaded) {
            $this->renderFilterFieldsPartial();
        }

        $this->renderFilterPanelPartial();
        $this->renderDependentFilterPartials();
        $this->refreshTabsPartial();
    }

    protected function applyDefaultFilters(): void
    {
        $this->canonicalizeFilters(prune: false);

        $filterManager = new FilterManager();
        $applied = $filterManager->applyDefaults(
            declaredFilters: $this->declaredFilters(),
            /** @phpstan-ignore assign.propertyType */
            filters: $this->filters,
        );

        $this->canonicalizeFilters(prune: false);
        $this->syncFilterPills();
        $this->draftFilters = FilterKey::encodeDraft($this->bagWithOperators());

        if ($applied) {
            $this->persistState('filters');
        }
    }

    /**
     * @throws Exception
     */
    public function clearFilter(string $field = ''): void
    {
        $this->forgetFilter($field);

        if ($this->emitClearFiltersEvent) {
            $this->dispatch('pg:events', ['event' => 'clearFilters', 'field' => $field, 'tableName' => $this->tableName]);
        }

        $this->commitFilters();
    }

    /**
     * @throws Exception
     */
    public function clearAllFilters(): void
    {
        $this->enabledFilters = [];
        $this->filters = [];
        $this->draftFilters = [];
        $this->filterOperators = [];
        $this->filterBuilder = ['match' => 'and', 'rows' => []];

        $this->notifyFilterWidgets(fn ($plugin) => $plugin->onFiltersCleared());

        $this->commitFilters();
    }

    /**
     * @param  array<string, array<string, mixed>>|null  $draft  DOM snapshot from pgFilterPanel.
     *                                                           When omitted, the Livewire `draftFilters`
     *                                                           property is used (tests / programmatic).
     *
     * @throws Exception
     */
    public function applyFilters(?array $draft = null): void
    {
        if (is_array($draft)) {
            $this->draftFilters = $draft;
        }

        $this->filters = $this->draftFilters;
        $this->canonicalizeFilters(prune: false);
        $this->normalizeFilterRecordsWithPlugins();

        $this->commitFilters();
    }

    public function resetFilters(): void
    {
        $this->draftFilters = FilterKey::encodeDraft($this->bagWithOperators());

        $this->notifyFilterWidgets(fn ($plugin) => $plugin->onFiltersRestored());

        if ($this->filterPanelLoaded) {
            $this->renderFilterFieldsPartial();
        }

        $this->renderFilterPanelPartial();
    }

    /** The SQL field a declared filter targets. */
    protected function declaredFilterField(mixed $filter): string
    {
        return $this->filterState()->declaredField($filter);
    }

    /**
     * Canonical bag key for any spelling of a declared filter field
     * (column, SQL field, encoded field, `_start`/`_end` bound).
     * Returns '' for fields no filter declares — the mass-assignment guard.
     */
    protected function filterBagKey(string $field): string
    {
        $aliases = $this->filterSchema()['aliases'];

        return $field === '' ? '' : ($aliases[$field] ?? $aliases[FilterKey::decode($field)] ?? '');
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function filterRecord(string $field): ?array
    {
        return $this->filterState()->record($field);
    }

    protected function forgetFilter(string $field): void
    {
        $key = $this->filterBagKey($field);

        if ($key === '' || ! isset($this->filters[$key])) {
            return;
        }

        $record = $this->filters[$key];
        $type = is_array($record) ? ($record['type'] ?? '') : '';

        if (is_string($type) && $type !== '') {
            $this->notifyFilterWidgets(fn ($plugin) => $plugin->onFilterCleared($key, $type));
        }

        unset($this->filters[$key]);
    }

    protected function canonicalizeFilters(bool $prune = true): void
    {
        $state = $this->filterState();
        $state->canonicalize($prune);
        $this->syncFilterState($state);
    }

    public function scrubClientFilters(): void
    {
        $state = $this->filterState();
        $state->scrub();
        $this->syncFilterState($state);
    }

    /**
     * Every spelling a declared filter can be keyed by, plus the type each bag
     * key carries. Memoized per request.
     *
     * @return array{aliases: array<string, string>, types: array<string, string>}
     */
    protected function filterSchema(): array
    {
        if ($this->filterSchemaCache !== null) {
            return $this->filterSchemaCache;
        }

        return $this->filterSchemaCache = $this->filterState()->schema();
    }

    /**
     * Re-key a filter bag so every declared filter sits under its canonical bag key.
     *
     * @param  array<string, mixed>  $bag
     * @return array<string, mixed>
     */
    protected function remapToBagKeys(array $bag): array
    {
        return $this->filterState()->remapToBagKeys($bag);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function bagWithOperators(): array
    {
        return $this->filterState()->bagWithOperators();
    }

    /**
     * Let the plugin that owns a filter type reshape its draft record before
     * it is applied (e.g. Flatpickr turning a formatted range into start/end).
     * A plugin returning null drops the filter.
     */
    protected function normalizeFilterRecordsWithPlugins(): void
    {
        foreach ($this->filters as $field => $record) {
            if (! is_string($field) || ! Turbine::isFilterRecord($record)) {
                continue;
            }

            $normalized = $record;

            $this->notifyFilterWidgets(function ($plugin) use ($field, &$normalized) {
                if (is_array($normalized)) {
                    $normalized = $plugin->normalizeFilterRecord($field, $normalized);
                }
            });

            if ($normalized === null) {
                unset($this->filters[$field]);

                continue;
            }

            $this->filters[$field] = $normalized;
        }
    }

    /**
     * @param  callable(PluginBase): void  $callback
     */
    protected function notifyFilterWidgets(callable $callback): void
    {
        $this->resolvePlugins();

        foreach ($this->getPlugins() as $plugin) {
            $callback($plugin);
        }
    }
}
