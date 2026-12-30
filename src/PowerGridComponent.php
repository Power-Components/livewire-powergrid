<?php

namespace PowerComponents\LivewirePowerGrid;

use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\{Factory, View};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Application;
use Illuminate\Pagination\{AbstractCursorPaginator, AbstractPaginator};
use Illuminate\Support\{Arr, Collection, Collection as BaseCollection};
use Illuminate\Support\Facades\Cache;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Attributes\Computed;
use Livewire\{Component, WithPagination};
use PowerComponents\LivewirePowerGrid\Exceptions\TableNameCannotCalledDefault;
use PowerComponents\LivewirePowerGrid\Plugins\PluginBase;
use PowerComponents\LivewirePowerGrid\Support\Actions\ResolvedActionRule;
use PowerComponents\LivewirePowerGrid\Support\{CellRenderer, ColumnViewModel, RowRenderer, ThemeManager};
use PowerComponents\LivewirePowerGrid\Themes\Theme;
use PowerComponents\Turbine\{Column, GridDefinition};
use PowerComponents\Turbine\Components\Rules\RuleManager;
use PowerComponents\Turbine\Contracts\Context;
use PowerComponents\Turbine\DataSource\{DataTransformer, ProcessDataSource};
use PowerComponents\Turbine\Support\State\State;
use Psr\SimpleCache\InvalidArgumentException;

/**
 * @property-read mixed $records
 * @property-read bool $hasColumnFilters
 * @property-read array<int, Column>|BaseCollection<int, Column> $visibleColumns
 * @property-read array<int, ColumnViewModel> $columnViewModels
 * @property-read string $realPrimaryKey
 *
 * @method mixed datasource(mixed ...$args)
 * @method mixed actions(mixed $row)
 * @method mixed actionsFromView(object $row)
 */
class PowerGridComponent extends Component implements Context
{
    use Concerns\Base;
    use Concerns\Checkbox;
    use Concerns\ColumnResize;
    use Concerns\Detail;
    use Concerns\Filter;
    use Concerns\FilterBuilder;
    use Concerns\HasActions;
    use Concerns\HasExport;
    use Concerns\HasHeaderElements;
    use Concerns\HasTabs;
    use Concerns\Hooks;
    use Concerns\Listeners;
    use Concerns\Persist;
    use Concerns\Radio;
    use Concerns\RespondsWithData;
    use Concerns\SoftDeletes;
    use Concerns\Sorting;
    use Concerns\State\ResolvesBeforeSearch;
    use Concerns\StickyColumns;
    use Concerns\Summarize;
    use Concerns\VirtualScroll;
    use WithPagination;

    /** @var array<string, PluginBase> */
    protected array $plugins = [];

    /**
     * Groups rows under a header per value of this column (its `field`). Rows are sorted by it
     * first, then by the table's sort, so each group is contiguous. Empty: no grouping.
     */
    public string $groupBy = '';

    public string $groupDirection = 'asc';

    /** The text of a row's group header; override to format the value. */
    public function groupLabel(object $row): string
    {
        $field = data_get($this->groupColumn(), 'field');

        $value = data_get($row, is_string($field) && $field !== '' ? $field : $this->groupBy);

        $value = match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof Htmlable => trim(strip_tags($value->toHtml())),
            $value instanceof \Stringable => (string) $value,
            default => $value,
        };

        return is_scalar($value) && (string) $value !== '' ? (string) $value : '—';
    }

    /** The title of the grouped column, printed before each group's label. */
    public function groupTitle(): string
    {
        $title = data_get($this->groupColumn(), 'title', '');

        return is_string($title) ? $title : '';
    }

    /** Whether rows are grouped: groupBy names a column (a client cannot group by anything else). */
    public function groupingActive(): bool
    {
        if ($this->groupBy === '' || ! $this->isValidSortField($this->groupBy)) {
            return false;
        }

        $column = $this->groupColumn();

        return $column !== null && ! (bool) data_get($column, 'forceHidden');
    }

    /** The column groupBy names, by its `field` or its `dataField`. */
    protected function groupColumn(): mixed
    {
        if ($this->groupBy === '') {
            return null;
        }

        return collect($this->declaredColumns())->first(
            fn ($column) => in_array($this->groupBy, [data_get($column, 'field'), data_get($column, 'dataField')], true)
        );
    }

    /** Whether a sort field (a column's `field` or `dataField`) is the grouped column. */
    protected function isGroupColumn(string $field): bool
    {
        $column = $this->groupColumn();

        return $column !== null && in_array($field, [data_get($column, 'field'), data_get($column, 'dataField')], true);
    }

    /** @return array{0: bool, 1: array<string, string>} */
    private function sortWithGroup(): array
    {
        if (! $this->groupingActive()) {
            return [$this->multiSort, $this->sortArray];
        }

        $rest = $this->multiSort
            ? $this->sortArray
            : (filled($this->sortField) ? [$this->sortField => $this->sortDirection] : []);

        // Turbine drops a multi-sort with any unknown field, which would drop the group order too.
        $rest = array_filter($rest, fn ($direction, $field) => ! $this->isGroupColumn((string) $field) && $this->isValidSortField((string) $field), ARRAY_FILTER_USE_BOTH);

        return [true, [$this->groupBy => $this->groupDirection === 'desc' ? 'desc' : 'asc'] + $rest];
    }

    public function state(): State
    {
        $this->scrubClientFilters();

        if (empty($this->columns)) {
            $this->columns = $this->declaredColumns();
        }

        [$multiSort, $sortArray] = $this->sortWithGroup();

        return new State(
            search: $this->search,
            sortField: $this->sortField ?: $this->groupBy,
            sortDirection: $this->sortDirection,
            multiSort: $multiSort,
            sortArray: $sortArray,
            filters: $this->filters,
            filterBuilder: $this->filterBuilder,
            softDeletes: $this->softDeletes,
            setUp: $this->setUp,
            columns: $this->columns,
            primaryKey: $this->primaryKey,
            primaryKeyAlias: $this->primaryKeyAlias,
            ignoreTablePrefix: $this->ignoreTablePrefix,
            // Toggle-columns shows hidden columns client-side, so their data must already be selected.
            pruneHiddenColumns: $this->pruneHiddenColumns && ! data_get($this->setUp, 'header.toggleColumns'),
            paginateRaw: $this->paginateRaw,
            isExporting: $this->isExporting,
            tableName: $this->tableName,
            supportModel: $this->supportModel,
        );
    }

    public function getCurrentTable(): string
    {
        return $this->currentTable;
    }

    public function setCurrentTable(string $table): void
    {
        $this->currentTable = $table;
    }

    /** @param  list<int|string>  $keys */
    public function setFilteredKeys(array $keys): void
    {
        $this->filtered = $keys;
    }

    /** @param  array<string, mixed>  $values */
    public function setSummaryValues(array $values): void
    {
        $this->summaryValues = $values;
    }

    public function resetToFirstPage(string $pageName = 'page'): void
    {
        if ((int) $this->getPage($pageName) === 1) {
            return;
        }

        $this->gotoPage(1, $pageName);
    }

    public function template(): ?Theme
    {
        return null;
    }

    public function resolvePlugins(): void
    {
        if (! empty($this->plugins)) {
            return;
        }

        $plugins = PowerGridManager::$plugins;

        foreach ($plugins as $plugin) {
            $pluginInstance = new $plugin($this);
            if ($pluginInstance->isEnabled()) {
                $this->plugins[$pluginInstance->name()] = $pluginInstance;
            }
        }
    }

    /** @return array<string, PluginBase> */
    public function getPlugins(): array
    {
        return $this->plugins;
    }

    /**
     * @param  string  $method
     * @param  array<int, mixed>  $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        $this->resolvePlugins();

        foreach ($this->plugins as $plugin) {
            if (method_exists($plugin, $method)) {
                return $plugin->$method(...$parameters);
            }
        }

        return parent::__call($method, $parameters);
    }

    /** @param  Column|array<string, mixed>|\stdClass  $column */
    public function renderColumnContent(Column|array|\stdClass $column, mixed $row): ?string
    {
        $field = data_get($column, 'dataField', data_get($column, 'field'));

        if (! is_string($field) || $field === '') {
            return null;
        }

        foreach ($this->plugins as $plugin) {
            if ($plugin->handles($column) && $plugin->isDeclaredField($field)) {
                return $plugin->render($column, $row);
            }
        }

        return null;
    }

    public function renderCells(object $row, int $rowIndex, ?int $childIndex, mixed $parentId, string|int $rowId): string
    {
        return (new CellRenderer($this))->render($row, $rowIndex, $childIndex, $rowId);
    }

    /**
     * The URL a row opens when clicked; null keeps the row inert. Links, buttons, inputs and other
     * interactive elements in the row keep their own click. Ctrl/Cmd or middle click opens a new tab.
     */
    public function rowUrl(object $row): ?string
    {
        $definition = $this->definition();

        return $definition instanceof GridDefinition ? $definition->rowUrl($row) : null;
    }

    /**
     * @param  ComponentAttributeBag  $attributes  the row's base bag (class, wire:key, ...)
     */
    public function rowAttributes(object $row, ComponentAttributeBag $attributes): ComponentAttributeBag
    {
        /** @var array<int, array<string, mixed>> $rules */
        $rules = (array) data_get($row, '__turbine_rules', []);

        $ruleClasses = [];
        $extra = [];

        foreach ($rules as $ruleData) {
            $rule = ResolvedActionRule::fromRowArray($ruleData);

            if (! $rule->appliesToRow() || $rule->forAction !== RuleManager::TYPE_ROWS) {
                continue;
            }

            $this->collectRowRuleAttributes($rule, $ruleClasses, $extra);
        }

        // Base values (row id, theme classes) are raw: escape them here, since the bag's __toString only escapes `"`.
        $attributes = new ComponentAttributeBag(array_map(
            static fn (mixed $value): mixed => is_scalar($value) && ! is_bool($value) ? e((string) $value) : $value,
            $attributes->getAttributes(),
        ));

        // merge() escapes the rule values (extra attributes and classes).
        return $attributes->merge(array_merge($extra, ['class' => implode(' ', $ruleClasses)]));
    }

    /**
     * @param  list<string>  $ruleClasses
     * @param  array<string, string>  $extra
     */
    private function collectRowRuleAttributes(ResolvedActionRule $rule, array &$ruleClasses, array &$extra): void
    {
        foreach ($rule->attributes as $key => $value) {
            if (is_array($value) && isset($value['key'], $value['value']) && is_scalar($value['key']) && is_scalar($value['value'])) {
                $nestedKey = (string) $value['key'];
                $extra[$nestedKey] ??= (string) $value['value'];

                continue;
            }

            if (! is_scalar($value)) {
                continue;
            }

            $value = (string) $value;

            if ($key === 'class') {
                $ruleClasses[] = $value;

                continue;
            }

            $key = (string) $key;
            $extra[$key] = isset($extra[$key])
                ? $extra[$key].' '.$value
                : $value;
        }
    }

    public function renderPluginZone(string $zone): string
    {
        $this->resolvePlugins();

        $html = '';

        foreach ($this->plugins as $plugin) {
            if ($plugin->handlesZone($zone)) {
                $html .= $plugin->renderZone($zone) ?? '';
            }
        }

        return $html;
    }

    public function renderPluginAssets(): string
    {
        $this->resolvePlugins();

        $html = '';

        foreach ($this->plugins as $plugin) {
            $html .= $plugin->renderAssets();
        }

        return str_contains($html, '<script>') ? PluginBase::renderAlpineRuntime().$html : $html;
    }

    public function boot(): void
    {
        $customTheme = $this->template();

        if (! $customTheme instanceof Theme) {
            /** @var string $themeClass */
            $themeClass = $this->customThemeClass() ?? config('livewire-powergrid.theme');
            $customTheme = app(PowerGridManager::resolveThemeClass($themeClass));
        }

        ThemeManager::clearCache();
        app()->instance('powergrid.theme', $customTheme);
    }

    public function hydrate(): void
    {
        $this->rebindServerOwnedState();
    }

    public function dehydrate(): void
    {
        $this->stripServerOwnedSnapshot();
    }

    /** Free for the application, which may call the parent. */
    public function updatedSetUp(): void {}

    /**
     * @throws TableNameCannotCalledDefault
     * @throws Exception|InvalidArgumentException
     */
    public function mount(): void
    {
        $this->readyToLoad = ! $this->deferLoading;

        $this->rebindServerOwnedState();

        $this->throwTableName();
        $this->throwColumnAction();

        $this->applyDefinitionSort();

        $this->restoreState();

        $this->applyDefaultFilters();

        $this->applyDefaultTab();

        $this->resolveSummarizeColumn();
    }

    public function fetchDatasource(): void
    {
        $this->readyToLoad = true;
    }

    public function updatedPaginators(): void
    {
        $this->checkboxAll = false;

        if ($this->allRecordsSelected()) {
            // Every page is selected: tick the new page's rows too.
            $this->selectCheckboxAll(true);
        }

        $this->renderGridPartials();
    }

    public function updated(string $name): void
    {
        if ($name === 'filters' || str_starts_with($name, 'filters.')) {
            $this->filtersUpdated($name);

            return;
        }

        if (str_contains($name, 'setUp.footer.perPage')) {
            // The current page may not exist with the new page size.
            $this->resetPage(data_get($this->setUp, 'footer.pageName', 'page'));

            $this->renderGridPartials();
        }
    }

    public function updatedSearch(): void
    {
        $this->gotoPage(1, data_get($this->setUp, 'footer.pageName'));

        $this->renderGridPartials();
        $this->refreshTabsPartial();
    }

    /** Register tbody/pagination (and optionally thead) as Livewire partials. */
    public function renderGridPartials(bool $includeThead = false): void
    {
        if (! function_exists('partials')) {
            return;
        }

        if ($this->usesFilterInline()) {
            $this->resolveFilters();
            $this->resolvePlugins();
        } else {
            $this->withoutFilterInstantiation(fn () => $this->resolvePlugins());
        }

        unset($this->hasColumnFilters);

        $partials = partials($this);

        if ($includeThead) {
            $partials->partial("pg-thead-{$this->tableName}", theme_view('table.thead'));
        }

        $partials
            ->partial("pg-tbody-{$this->tableName}", theme_view('table.tbody'))
            ->partial("pg-pagination-{$this->tableName}", theme_view('footer'));
    }

    /**
     * Re-render cells of one row as partials, one per `<td>` (the client marks those cells with the same names).
     * Falls back to the whole tbody when the row is shown elsewhere too: summaries or a custom row view.
     *
     * @param  list<string>|null  $fields  the columns' data fields; null renders every cell of the row
     */
    public function renderCellPartial(mixed $record, ?array $fields): void
    {
        if (! function_exists('partials')) {
            return;
        }

        $row = null;

        if (! $this->headerTotalColumn && ! $this->footerTotalColumn && RowRenderer::canRenderDirect() && $record !== null && $record !== false) {
            $row = $this->transformRows((new DataTransformer($this))->transform(collect([$record]))->collection)->first();
        }

        $rowId = data_get($row, $this->realPrimaryKey);
        $cells = is_object($row) && (is_int($rowId) || is_string($rowId))
            ? (new CellRenderer($this))->renderColumns($fields, $row, $rowId)
            : [];

        if ($cells === []) {
            $this->renderGridPartials();

            return;
        }

        $partials = [];

        foreach ($cells as $column => $html) {
            $partials["pg-cell-{$this->tableName}-{$rowId}-{$column}"] = $html;
        }

        partials($this)->renderPartial($this, fn () => $partials);
    }

    /** Call from an action that changed no data: the response renders nothing, so the datasource is not queried. */
    protected function skipGridRender(): void
    {
        $this->skipRender();
    }

    #[Computed]
    public function hasColumnFilters(): bool
    {
        return collect($this->columns)
            ->filter(fn ($column) => filled(data_get($column, 'filters')))->count() > 0;
    }

    /** @return BaseCollection<int, Column> */
    #[Computed]
    public function visibleColumns(): BaseCollection
    {
        $declaredFields = collect($this->declaredColumns())
            ->map(fn ($column) => $this->columnString($column, 'dataField') ?: $this->columnString($column, 'field'))
            ->filter()
            ->flip();

        /** @var BaseCollection<int, Column> $columns */
        $columns = collect($this->columns)
            ->where('forceHidden', false)
            ->filter(function ($column) use ($declaredFields): bool {
                if ((bool) data_get($column, 'isAction') || (bool) data_get($column, 'index')) {
                    return true;
                }

                $field = $this->columnString($column, 'dataField') ?: $this->columnString($column, 'field');

                return isset($declaredFields[$field]);
            })
            ->map(function ($column) {
                /** @var Column $column */
                data_forget($column, 'rawQueries');

                return $column;
            });

        return $columns;
    }

    /**
     * @return array<int, ColumnViewModel>
     */
    #[Computed]
    public function columnViewModels(): array
    {
        $tdClass = theme('table.layout.td');
        $rawFields = config('livewire-powergrid.escape_closure_fields', true) ? [] : $this->fields()->rawFields;

        return collect($this->visibleColumns)
            ->map(function ($column) use ($tdClass, $rawFields) {
                $field = $this->columnString($column, 'field');
                $dataField = $this->columnString($column, 'dataField');
                $contentClassField = $this->columnString($column, 'contentClassField');
                /** @var array<array-key, mixed>|string $contentClasses */
                $contentClasses = data_get($column, 'contentClasses', []);
                $alignRaw = data_get($column, 'align');
                $align = is_string($alignRaw) && $alignRaw !== '' ? $alignRaw : null;
                $alignClasses = ColumnViewModel::alignmentClasses($align);
                $bodyClass = $this->columnString($column, 'bodyClass');
                $bodyStyle = $this->columnString($column, 'bodyStyle');
                $hidden = (bool) data_get($column, 'hidden');
                $stickyKey = $this->stickyKey($column);

                $customView = data_get($column, 'customContent.view');
                $customParams = data_get($column, 'customContent.params', []);

                return new ColumnViewModel(
                    column: $column,
                    field: $field,
                    dataField: $dataField !== '' ? $dataField : $field,
                    isAction: (bool) data_get($column, 'isAction'),
                    index: (bool) data_get($column, 'index'),
                    contentClassField: $contentClassField,
                    contentClasses: $contentClasses,
                    hasCustomContent: is_string($customView) && $customView !== '',
                    customView: is_string($customView) ? $customView : null,
                    customParams: is_array($customParams) ? $customParams : [],
                    tdClass: Arr::toCssClasses([$tdClass, $bodyClass, $alignClasses]),
                    tdStyle: Arr::toCssStyles(array_filter(['display:none' => $hidden, $bodyStyle, $this->stickyStyle($stickyKey)])),
                    // contentClassField and array contentClasses depend on the row, so they resolve per cell
                    spanClassStatic: is_array($contentClasses) || $contentClassField !== ''
                        ? null
                        : Arr::toCssClasses([$contentClasses]),
                    align: $align,
                    alignClasses: $alignClasses,
                    rawHtml: isset($rawFields[$field]),
                    stickyAttributes: $this->stickyAttributes($stickyKey, $this->stickySide($column)),
                );
            })
            ->values()
            ->all();
    }

    private function columnString(mixed $column, string $key): string
    {
        $value = data_get($column, $key, '');

        return is_scalar($value) ? (string) $value : '';
    }

    #[Computed]
    protected function records(): mixed
    {
        $this->scrubClientFilters();

        if (! $this->readyToLoad) {
            return collect();
        }

        $records = (bool) data_get($this->setUp, 'cache.enabled')
            ? $this->getRecordsFromCache()
            : $this->getRecordsDataSource();

        // Here, not in render(): a page change or a sort renders only the table body.
        $this->hydrateSummaries();

        return $records;
    }

    private function getRecordsFromCache(): mixed
    {
        /** @var int $ttl */
        $ttl = data_get($this->setUp, 'cache.ttl');

        $tag = $this->summariesCacheTag();
        $cacheKey = implode('-', $this->getCacheKeys()).'-'.$this->cacheScopeKey();

        $getCacheClosure = fn () => $this->withPowerGridMaxPerPage(fn () => ProcessDataSource::make($this)->get());

        /** @var array{results: mixed, transformTime: float} $results */
        $results = Cache::supportsTags()
            ? Cache::tags($tag)->remember($cacheKey, $ttl, $getCacheClosure)
            : Cache::remember($tag.'-'.$cacheKey, $ttl, $getCacheClosure);

        return $this->applyAfterQuery($results['results']);
    }

    /** @return AbstractPaginator<int, mixed>|AbstractCursorPaginator<int, mixed>|MorphToMany<Model, Model>|BaseCollection<int, mixed>
     * @throws \Throwable
     */
    private function getRecordsDataSource(): AbstractPaginator|AbstractCursorPaginator|MorphToMany|BaseCollection
    {
        $processResult = $this->withPowerGridMaxPerPage(fn () => ProcessDataSource::make($this)->get());

        return $this->applyAfterQuery($processResult['results']);
    }

    /**
     * Turbine caps pages with `turbine.max_per_page`. Apply PowerGrid's own limit only while
     * this grid fetches, so other Turbine grids keep the app's turbine config.
     * shortcut: swaps global config for the call, upgrade when Turbine reads the limit from grid state.
     *
     * @template T
     *
     * @param  \Closure(): T  $fetch
     * @return T
     */
    private function withPowerGridMaxPerPage(\Closure $fetch): mixed
    {
        $turbineMax = config('turbine.max_per_page');

        config(['turbine.max_per_page' => config('livewire-powergrid.max_per_page', $turbineMax)]);

        try {
            return $fetch();
        } finally {
            config(['turbine.max_per_page' => $turbineMax]);
        }
    }

    /** @return AbstractPaginator<int, mixed>|AbstractCursorPaginator<int, mixed>|MorphToMany<Model, Model>|BaseCollection<int, mixed> */
    private function applyAfterQuery(mixed $results): AbstractPaginator|AbstractCursorPaginator|MorphToMany|BaseCollection
    {
        if ($results instanceof AbstractPaginator || $results instanceof AbstractCursorPaginator) {
            $results->setCollection($this->transformRows($results->getCollection()));

            return $results;
        }

        if ($results instanceof BaseCollection) {
            return $this->transformRows($results);
        }

        /** @var MorphToMany<Model, Model>|Collection<int, mixed> $results */
        return $results;
    }

    /** @return list<string|false> */
    protected function getCacheKeys(): array
    {
        return [
            json_encode(['page' => $this->getPage()]),
            json_encode(['perPage' => data_get($this->setUp, 'footer.perPage')]),
            json_encode(['search' => $this->search]),
            json_encode(['sortDirection' => $this->sortDirection]),
            json_encode(['sortField' => $this->sortField]),
            json_encode(['filters' => $this->filters]),
            json_encode(['sortArray' => $this->sortArray]),
            json_encode(['filterBuilder' => $this->filterBuilder]),
            json_encode(['softDeletes' => $this->softDeletes]),
            json_encode(['activeTab' => $this->activeTab]),
        ];
    }

    /**
     * @throws Exception
     */
    private function throwColumnAction(): void
    {
        $hasColumnAction = collect($this->columns())
            ->filter(fn ($column) => data_get($column, 'isAction') === true)
            ->isEmpty();

        if ($hasColumnAction && method_exists(get_called_class(), 'actions')) {
            throw new Exception('To display \'actions\' you must define `Column::action(\'Action\')` in the columns method');
        }
    }

    /**
     * @throws TableNameCannotCalledDefault
     */
    private function throwTableName(): void
    {
        if (blank($this->tableName) || $this->tableName === 'default') {
            throw new TableNameCannotCalledDefault();
        }
    }

    #[Computed]
    public function processEmptyState(): string
    {
        $emptyState = $this->renderEmptyState();

        if ($emptyState instanceof View) {
            return $emptyState->with(
                [
                    'emptyState' => trans('livewire-powergrid::datatable.labels.no_data'),
                    'data' => [],
                ]
            )->render();
        }

        return "<span>{$emptyState}</span>";
    }

    public function renderEmptyState(): string|View
    {
        return $this->noDataLabel();
    }

    /** @deprecated since 7.x, use renderEmptyState() instead */
    public function noDataLabel(): string|View
    {
        /** @var view-string $viewName */
        $viewName = theme_view('table.no-data-label');

        return view($viewName);
    }

    /** @return array<string, mixed> */
    public function getPublicPropertiesDefinedInComponent(): array
    {
        return collect((new \ReflectionClass($this))->getProperties(\ReflectionProperty::IS_PUBLIC))
            ->where('class', get_class($this))
            ->pluck('name')
            ->intersect(array_keys($this->all()))
            ->mapWithKeys(function ($property): array {
                /** @var string $property */
                return [$property => $this->{$property}];
            })
            ->all();
    }

    #[Computed]
    public function total(): ?int
    {
        $records = $this->records;

        if ($records instanceof LengthAwarePaginator) {
            return $records->total();
        }

        if ($records instanceof \Countable || is_array($records)) {
            return count($records);
        }

        if (is_object($records) && method_exists($records, 'total')) {
            $total = $records->total(...)();

            return is_int($total) ? $total : 0;
        }

        if (is_object($records) && method_exists($records, 'count')) {
            $count = $records->count(...)();

            return is_int($count) ? $count : 0;
        }

        return 0;
    }

    public function render(): Application|Factory|View
    {
        $this->scrubClientFilters();
        $this->syncFilterPills();

        // Partials leave the inline filter row alone; without them this render draws it again, options included.
        if (! config('powergrid-partials.enabled', true) || ! partials($this)->shouldSkipRender()) {
            $this->inlineFiltersResolved = false;
        }

        $this->resolveFilters();
        $this->resolvePlugins();

        if ($this->hasSummarizeInColumns()) {
            $this->records; // @phpstan-ignore-line
        }

        /** @var view-string $viewName */
        $viewName = theme_view('table');

        return view($viewName);
    }
}
