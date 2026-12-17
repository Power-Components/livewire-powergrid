<?php

namespace PowerComponents\LivewirePowerGrid\Support;

use Closure;
use Illuminate\Support\Collection;
use PowerComponents\Turbine\Support\FilterTypes;
use PowerComponents\Turbine\Turbine;

/**
 * Pure-PHP filter state container and operations outside Livewire.
 *
 * Centralizes schema derivation, canonical bag key resolution, client scrubbing,
 * normalization, operator merging, pill derivation, and panel column ordering.
 */
final class FilterState
{
    /** @var array{aliases: array<string, string>, types: array<string, string>}|null */
    private ?array $schemaCache = null;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<array-key, mixed>  $declaredFilters
     * @param  array<string, string>  $filterOperators
     * @param  array<string, mixed>  $filterBuilder
     * @param  array<int|string, mixed>  $columns
     */
    public function __construct(
        public array $filters = [],
        public array $declaredFilters = [],
        public array $filterOperators = [],
        public array $filterBuilder = ['match' => 'and', 'rows' => []],
        public array $columns = [],
    ) {}

    public function declaredField(mixed $filter): string
    {
        $field = data_get($filter, 'field');

        return is_string($field) ? $field : '';
    }

    /**
     * Map of every client-facing filter key (column, SQL field, encoded field,
     * `_start`/`_end` bound) to its canonical bag key, plus canonical key => type.
     *
     * @return array{aliases: array<string, string>, types: array<string, string>}
     */
    public function schema(): array
    {
        if ($this->schemaCache !== null) {
            return $this->schemaCache;
        }

        if ($this->declaredFilters === []) {
            return ['aliases' => [], 'types' => []];
        }

        $aliases = $bounds = $types = [];

        foreach ($this->declaredFilters as $filter) {
            $field = $this->declaredField($filter);
            $column = data_get($filter, 'column');
            $column = is_string($column) && $column !== '' ? $column : $field;
            $bagKey = Turbine::filterBagKey($column, $field !== '' ? $field : null);

            if ($bagKey === '') {
                continue;
            }

            foreach ([$bagKey, $field, $column, FilterKey::encode($field), FilterKey::encode($column)] as $alias) {
                if ($alias !== '') {
                    $aliases[$alias] ??= $bagKey;
                }
            }

            $type = data_get($filter, 'key');

            if (! is_string($type) || $type === '') {
                continue;
            }

            $types[$bagKey] ??= Turbine::normalizeFilterType($type);

            if ($type === 'number' && $field !== '') {
                $bounds[$field.'_start'] = $bagKey;
                $bounds[$field.'_end'] = $bagKey;
            }
        }

        // Bounds are aliases of last resort: a real filter field always wins.
        return $this->schemaCache = ['aliases' => $aliases + $bounds, 'types' => $types];
    }

    /**
     * Canonical bag key for any spelling of a declared filter field
     * (column, SQL field, encoded field, `_start`/`_end` bound).
     * Returns '' for fields no filter declares — the mass-assignment guard.
     */
    public function bagKey(string $field): string
    {
        $aliases = $this->schema()['aliases'];

        return $field === '' ? '' : ($aliases[$field] ?? $aliases[FilterKey::decode($field)] ?? '');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function record(string $field): ?array
    {
        $record = $this->filters[$this->bagKey($field) ?: $field] ?? null;

        /** @var array<string, mixed>|null $record */
        return Turbine::isFilterRecord($record) ? $record : null;
    }

    public function putRecord(string $field, string $type, mixed $value, mixed $op = null, ?string $label = null): void
    {
        $key = $this->bagKey($field) ?: $field;
        $existing = is_array($this->filters[$key] ?? null) ? $this->filters[$key] : [];
        $record = ['type' => $type, 'value' => $value];

        $resolvedOp = $op ?? $existing['op'] ?? null;

        if (is_string($resolvedOp) && $resolvedOp !== '') {
            $record['op'] = $resolvedOp;
        }

        if (filled($label)) {
            $record['label'] = $label;
        }

        $this->filters[$key] = $record;
    }

    public function forget(string $field): void
    {
        $key = $this->bagKey($field);

        if ($key !== '') {
            unset($this->filters[$key], $this->filterOperators[$key]);

            return;
        }

        unset($this->filters[$field], $this->filterOperators[$field]);
    }

    /**
     * Re-key and normalize the filters bag in place.
     */
    public function canonicalize(bool $prune = true): void
    {
        $this->filters = $this->remapToBagKeys($this->filters);
        $this->normalizeRecords($prune);
    }

    /**
     * Null out array values on filter records that do not accept arrays, and
     * clear array values on filterBuilder rows from client-hydrated properties.
     */
    public function scrub(): void
    {
        $types = $this->schema()['types'];

        foreach ($this->filters as $field => $record) {
            if (! is_string($field) || ! is_array($record)) {
                continue;
            }

            if (isset($types[$field])) {
                $record['type'] = $types[$field];
            }

            $type = $record['type'] ?? '';
            $value = $record['value'] ?? null;

            if (is_array($value) && ! FilterTypes::acceptsArray(is_string($type) ? $type : '', array_is_list($value))) {
                $record['value'] = null;
            }

            $this->filters[$field] = $record;
        }

        $this->scrubFilterBuilderRows();
    }

    /**
     * Re-key a filter bag so every declared filter sits under its canonical bag key.
     *
     * @param  array<string, mixed>  $bag
     * @return array<string, mixed>
     */
    public function remapToBagKeys(array $bag): array
    {
        $remapped = [];

        foreach ($bag as $key => $entry) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $canonical = $this->bagKey($key) ?: FilterKey::decode($key);

            if (isset($remapped[$canonical]) && is_array($remapped[$canonical]) && is_array($entry)) {
                $remapped[$canonical] = array_merge($remapped[$canonical], $entry);

                continue;
            }

            $remapped[$canonical] = $entry;
        }

        return $remapped;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bagWithOperators(): array
    {
        /** @var array<string, array<string, mixed>> $bag */
        $bag = [];

        foreach ($this->filters as $field => $record) {
            if (is_string($field) && is_array($record)) {
                $bag[$field] = $record;
            }
        }

        foreach ($this->filterOperators as $field => $op) {
            if (! is_string($op) || $op === '') {
                continue;
            }

            if (isset($bag[$field])) {
                $bag[$field]['op'] ??= $op;

                continue;
            }

            $bag[$field] = ['op' => $op];
        }

        return $bag;
    }

    /**
     * @param  list<array<string, mixed>>  $enabledFilters
     */
    public function activeCount(array $enabledFilters): int
    {
        return collect($enabledFilters)
            ->reject(fn ($filter) => ($filter['source'] ?? null) === 'filterBuilder')
            ->map(fn ($filter) => is_string($field = data_get($filter, 'field')) ? $field : '')
            ->filter(fn ($field) => $field !== '')
            ->unique()
            ->count();
    }

    /**
     * @param  list<array<string, mixed>>  $existingEnabledFilters
     * @return list<array<string, mixed>>
     */
    public function addEnabledFilter(array $existingEnabledFilters, string $field, ?string $label): array
    {
        $key = $this->bagKey($field);

        if ($key === '') {
            return $existingEnabledFilters;
        }

        $label ??= $key;
        $pill = ['field' => $key, 'label' => $label];

        $replaced = false;
        $updated = array_map(function ($existing) use ($key, $pill, &$replaced) {
            if (($existing['field'] ?? null) === $key) {
                $replaced = true;

                return $pill;
            }

            return $existing;
        }, $existingEnabledFilters);

        if (! $replaced) {
            $updated[] = $pill;
        }

        return $updated;
    }

    /**
     * @param  list<array<string, mixed>>  $previousEnabledFilters
     * @param  (Closure(string): mixed)|null  $computedDatasourceResolver
     * @return list<array<string, mixed>>
     */
    public function syncPills(
        bool $showValue,
        array $previousEnabledFilters = [],
        ?Closure $computedDatasourceResolver = null,
    ): array {
        $labels = $this->filterPillLabels() + $this->stampedFilterPillLabels($previousEnabledFilters);
        $previous = collect($previousEnabledFilters)
            ->reject(fn ($pill) => ($pill['source'] ?? null) === 'filterBuilder')
            ->keyBy('field')
            ->all();

        return $this->rebuildEnabledFilters($showValue, $labels, $previous, $computedDatasourceResolver);
    }

    /**
     * @param  array<string, string>  $labels
     * @param  array<array-key, mixed>  $previous
     * @param  (Closure(string): mixed)|null  $computedDatasourceResolver
     * @return list<array<string, mixed>>
     */
    public function rebuildEnabledFilters(
        bool $showValue,
        array $labels = [],
        array $previous = [],
        ?Closure $computedDatasourceResolver = null,
    ): array {
        $pills = [];
        $seen = [];

        foreach ($this->declaredFilters as $filter) {
            $key = $this->bagKey($this->declaredField($filter));

            if ($key === '' || isset($seen[$key])) {
                continue;
            }

            $record = $this->record($key);

            if ($record === null) {
                continue;
            }

            $seen[$key] = true;
            $pills[] = $this->buildFilterPill($key, $filter, $record, $labels, $previous, $showValue, $computedDatasourceResolver);
        }

        return $pills;
    }

    /**
     * Current values of the filters this one depends on, keyed by field.
     *
     * @param  array<array-key, mixed>  $depends
     * @return array<array-key, mixed>
     */
    public function dependsValues(array $depends): array
    {
        if (! $depends || ! $this->filters) {
            return $depends;
        }

        $values = [];

        foreach ($depends as $field) {
            if (! is_string($field)) {
                continue;
            }

            $record = $this->filters[$field] ?? null;
            $values[$field] = is_array($record) ? ($record['value'] ?? null) : null;
        }

        return $values;
    }

    /**
     * A view-safe copy: the server-only keys (closures, query objects) removed.
     *
     * @param  list<string>  $keys
     */
    public function withoutServerOnlyKeys(mixed $filter, array $keys): mixed
    {
        $copy = is_object($filter) ? clone $filter : $filter;

        foreach ($keys as $key) {
            data_forget($copy, $key);
        }

        return $copy;
    }

    /**
     * @param  list<mixed>  $columns
     * @return array<string, list<int>>
     */
    public function indexColumnsByField(array $columns): array
    {
        $index = [];

        foreach ($columns as $position => $column) {
            foreach ([data_get($column, 'field'), data_get($column, 'dataField')] as $key) {
                if (is_string($key) && $key !== '' && ! in_array($position, $index[$key] ?? [], true)) {
                    $index[$key][] = $position;
                }
            }
        }

        return $index;
    }

    /**
     * Filter-bearing columns for dropdown/flyout panels.
     * Uses Filter::order() when set, otherwise the filters() array index.
     *
     * @param  iterable<array-key, mixed>|null  $columns
     * @return Collection<int, mixed>
     */
    public function sortedPanelColumns(?iterable $columns = null): Collection
    {
        $hasFilter = fn ($column) => filled(data_get($column, 'filters'));
        $source = collect($columns ?? [])->filter($hasFilter);

        if ($source->isEmpty()) {
            $source = collect($this->columns)->filter($hasFilter);
        }

        $declarationOrder = collect($this->declaredFilters)
            ->values()
            ->mapWithKeys(fn ($filter, int $index) => [self::panelOrderKey($filter, 'field') ?: (string) $index => $index]);

        return $source
            ->sortBy(function ($column) use ($declarationOrder): string {
                $declared = $declarationOrder->get(self::panelOrderKey($column, 'filters.field'), PHP_INT_MAX);
                $explicit = data_get($column, 'filters.order');

                return sprintf('%010d-%010d', is_numeric($explicit) ? (int) $explicit : $declared, $declared);
            })
            ->values();
    }

    private function scrubFilterBuilderRows(): void
    {
        $rows = $this->filterBuilder['rows'] ?? null;

        if (! is_array($rows)) {
            return;
        }

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            foreach (['value', 'value2'] as $key) {
                if (is_array($row[$key] ?? null)) {
                    $row[$key] = null;
                }
            }

            $rows[$index] = $row;
        }

        $this->filterBuilder['rows'] = array_values($rows);
    }

    private function normalizeRecords(bool $prune): void
    {
        $types = $this->schema()['types'];

        foreach ($this->filters as $field => $record) {
            if (! is_string($field) || ! is_array($record)) {
                continue;
            }

            $record = $this->normalizeSingleRecord($field, $record, $types);
            $this->filters[$field] = $record;

            // `dynamic` is a free-form bag of FilterDynamic paths, not a record.
            if (! $prune || $field === 'dynamic') {
                continue;
            }

            if (! Turbine::isFilterRecord($record) || ! Turbine::isFilterActive($record)) {
                unset($this->filters[$field]);
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @param  array<string, string>  $types
     * @return array<array-key, mixed>
     */
    private function normalizeSingleRecord(string $field, array $record, array $types): array
    {
        if (! isset($record['type']) && isset($types[$field])) {
            $record['type'] = $types[$field];
        }

        $op = $this->resolveFilterOperator($field, $record);

        if ($op !== null) {
            $record['op'] = $op;
        }

        if (Turbine::isValuelessFilterOperator($op)) {
            $record['type'] ??= 'input_text';
            $record['value'] = null;
        }

        if (($record['type'] ?? null) === 'number' && is_array($record['value'] ?? null)) {
            $record['value'] = array_filter($record['value'], fn ($bound) => filled($bound));
        }

        return $record;
    }

    /**
     * @param  array<array-key, mixed>  $record
     */
    private function resolveFilterOperator(string $field, array $record): ?string
    {
        $op = $record['op'] ?? null;
        $op = is_array($op) ? collect($op)->values()->first() : $op;

        if (is_string($op) && $op !== '') {
            return $this->filterOperators[$field] = $op;
        }

        $remembered = $this->filterOperators[$field] ?? null;

        return is_string($remembered) && $remembered !== '' ? $remembered : null;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  array<string, string>  $labels
     * @param  array<array-key, mixed>  $previous
     * @param  (Closure(string): mixed)|null  $computedDatasourceResolver
     * @return array<string, mixed>
     */
    private function buildFilterPill(
        string $key,
        mixed $filter,
        array $record,
        array $labels,
        array $previous,
        bool $showValue,
        ?Closure $computedDatasourceResolver = null,
    ): array {
        $recordLabel = $record['label'] ?? null;
        $pill = [
            'field' => $key,
            'label' => (is_string($recordLabel) && $recordLabel !== '') ? $recordLabel : ($labels[$key] ?? $key),
        ];

        if (Turbine::isValuelessFilterOperator($record['op'] ?? null)) {
            $pill['disabled'] = true;
        }

        if ($showValue) {
            // Resolve only when the record changed: select labels may run a dataSource query.
            $valueKey = md5((string) json_encode([$record['type'] ?? null, $record['value'] ?? null, $record['op'] ?? null]));
            $cached = $previous[$key] ?? null;
            $value = is_array($cached) && ($cached['valueKey'] ?? null) === $valueKey
                ? $this->pillText($cached['value'] ?? '')
                : $this->filterPillValue($filter, $record, $computedDatasourceResolver);

            $pill['valueKey'] = $valueKey;

            if ($value !== '') {
                $pill['value'] = $value;
            }
        }

        return $pill;
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  (Closure(string): mixed)|null  $computedDatasourceResolver
     */
    private function filterPillValue(
        mixed $filter,
        array $record,
        ?Closure $computedDatasourceResolver = null,
    ): string {
        $value = $record['value'] ?? null;
        $op = $record['op'] ?? null;
        $op = is_array($op) ? collect($op)->values()->first() : $op;

        if (Turbine::isValuelessFilterOperator($op)) {
            return $this->pillText(trans('livewire-powergrid::datatable.input_text_options.'.$this->pillText($op)));
        }

        return match ($record['type'] ?? null) {
            'boolean' => $this->pillText(data_get($filter, filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'trueLabel' : 'falseLabel')),
            'select', 'multi_select' => $this->filterOptionLabels($filter, (array) $value, $computedDatasourceResolver),
            'number' => $this->filterRangeText(data_get($value, 'start'), data_get($value, 'end')),
            'date', 'datetime' => $this->pillText(data_get($value, 'formatted'))
                ?: $this->filterRangeText(data_get($value, 'start'), data_get($value, 'end')),
            default => $this->pillText($value),
        };
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  (Closure(string): mixed)|null  $computedDatasourceResolver
     */
    private function filterOptionLabels(
        mixed $filter,
        array $values,
        ?Closure $computedDatasourceResolver = null,
    ): string {
        if (is_object($filter) && method_exists($filter, 'execute')) {
            $filter = (clone $filter)->execute();
        }

        $computed = data_get($filter, 'computedDatasource');
        $options = is_string($computed) && $computed !== '' && $computedDatasourceResolver !== null
            ? $computedDatasourceResolver($computed)
            : data_get($filter, 'dataSource');

        if ($options instanceof Closure) {
            $options = $options($this->dependsValues((array) data_get($filter, 'depends')));
        }

        $optionValue = $this->pillText(data_get($filter, 'optionValue'));
        $optionLabel = $this->pillText(data_get($filter, 'optionLabel'));
        $labels = [];

        foreach (is_iterable($options) ? $options : [] as $option) {
            $labels[$this->pillText(data_get($option, $optionValue))] = $this->pillText(data_get($option, $optionLabel));
        }

        return collect($values)
            ->map(fn ($value) => $this->pillText($value))
            ->filter(fn (string $value) => $value !== '')
            ->map(fn (string $value) => ($labels[$value] ?? '') ?: $value)
            ->implode(', ');
    }

    private function filterRangeText(mixed $start, mixed $end): string
    {
        $start = $this->pillText($start);
        $end = $this->pillText($end);

        return match (true) {
            $start !== '' && $end !== '' => "{$start} - {$end}",
            $start !== '' => "≥ {$start}",
            $end !== '' => "≤ {$end}",
            default => '',
        };
    }

    private function pillText(mixed $value): string
    {
        if (is_array($value)) {
            $flat = array_filter(array_map(fn ($item) => is_scalar($item) ? (string) $item : '', $value), fn ($item) => $item !== '');

            return implode(', ', $flat);
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<string, string>
     */
    private function filterPillLabels(): array
    {
        $labels = $this->columnFilterPillLabels();

        foreach ($this->declaredFilters as $filter) {
            $field = $this->declaredField($filter);
            $key = $this->bagKey($field);
            $filterLabel = data_get($filter, 'label');

            if ($key !== '' && is_string($filterLabel) && $filterLabel !== '') {
                $labels[$key] = $filterLabel;
            }
        }

        return $labels;
    }

    /**
     * @return array<string, string>
     */
    private function columnFilterPillLabels(): array
    {
        $labels = [];

        foreach ($this->columns as $column) {
            $title = data_get($column, 'title');

            if (! is_string($title) || $title === '') {
                continue;
            }

            foreach ([data_get($column, 'field'), data_get($column, 'dataField'), data_get($column, 'filters.field')] as $field) {
                if (is_string($field) && ($key = $this->bagKey($field) ?: $field) !== '') {
                    $labels[$key] = $title;
                }
            }
        }

        return $labels;
    }

    /**
     * @param  list<array<string, mixed>>  $enabledFilters
     * @return array<string, string>
     */
    private function stampedFilterPillLabels(array $enabledFilters): array
    {
        $labels = [];

        foreach ($enabledFilters as $pill) {
            $field = $pill['field'] ?? null;
            $label = $pill['label'] ?? null;

            if (is_string($field) && is_string($label) && $label !== '') {
                $labels[$field] = $label;
            }
        }

        return $labels;
    }

    private static function panelOrderKey(mixed $subject, string $path): string
    {
        $field = data_get($subject, $path);

        return is_string($field) || is_numeric($field) ? (string) $field : '';
    }
}
