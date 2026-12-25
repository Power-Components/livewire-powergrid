<?php

namespace PowerComponents\LivewirePowerGrid\Concerns;

use Livewire\Attributes\{Computed, Locked};
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\PowerGridFields;
use PowerComponents\Turbine\Components\Filters\FilterBase;
use PowerComponents\Turbine\Contracts\GridSchema;

trait Base
{
    private const SNAPSHOT_COLUMN_KEYS = ['field', 'dataField', 'hidden', 'forceHidden', 'isAction'];

    #[Locked]
    public string $primaryKey = 'id';

    #[Locked]
    public ?string $primaryKeyAlias = null;

    public bool $ignoreTablePrefix = true;

    #[Locked]
    public string $tableName = '';

    /** @var array<string, mixed> */
    public array $setUp = [];

    public bool $deferLoading = false;

    public bool $readyToLoad = false;

    #[Locked]
    public string $loadingComponent = '';

    /** @var list<mixed> */
    public array $columns = [];

    public string $search = '';

    public string $currentTable = '';

    public bool $supportModel = true;

    public bool $paginateRaw = false;

    public bool $isExporting = false;

    public bool $pruneHiddenColumns = true;

    /**
     * Rebuild `$setUp` / `$columns` from the server-declared methods and copy
     * only client-owned fields (column hidden flags, footer perPage).
     *
     * @param  list<mixed>  $incomingColumns
     * @param  array<string, mixed>  $incomingSetUp
     */
    protected function rebindServerOwnedState(array $incomingColumns = [], array $incomingSetUp = []): void
    {
        $incomingColumns = $incomingColumns !== [] ? $incomingColumns : $this->columns;
        $incomingSetUp = $incomingSetUp !== [] ? $incomingSetUp : $this->setUp;

        $this->setUp = $this->resolvedSetUp();

        $this->overlayFooterPerPage($incomingSetUp);

        $this->declaredColumnsCache = null;
        $this->columns = array_map(
            static fn ($column) => is_object($column) ? clone $column : $column,
            $this->declaredColumns(),
        );
        $this->overlayColumnHidden($incomingColumns);
        $this->reorderColumns(array_map(static fn ($column) => data_get($column, 'field'), $incomingColumns));

        unset($this->visibleColumns, $this->columnViewModels, $this->hasColumnFilters);
    }

    // #[Locked] is lost when a subclass redeclares the property; reject client writes the same way.
    public function updatingPrimaryKey(): void
    {
        throw new CannotUpdateLockedPropertyException('primaryKey');
    }

    public function updatingPrimaryKeyAlias(): void
    {
        throw new CannotUpdateLockedPropertyException('primaryKeyAlias');
    }

    public function updatingTableName(): void
    {
        throw new CannotUpdateLockedPropertyException('tableName');
    }

    public function updatingLoadingComponent(): void
    {
        throw new CannotUpdateLockedPropertyException('loadingComponent');
    }

    public function updatingIgnoreTablePrefix(): void
    {
        throw new CannotUpdateLockedPropertyException('ignoreTablePrefix');
    }

    public function updatingCurrentTable(): void
    {
        throw new CannotUpdateLockedPropertyException('currentTable');
    }

    public function updatingSupportModel(): void
    {
        throw new CannotUpdateLockedPropertyException('supportModel');
    }

    public function updatingPaginateRaw(): void
    {
        throw new CannotUpdateLockedPropertyException('paginateRaw');
    }

    public function updatingIsExporting(): void
    {
        throw new CannotUpdateLockedPropertyException('isExporting');
    }

    public function updatingPruneHiddenColumns(): void
    {
        throw new CannotUpdateLockedPropertyException('pruneHiddenColumns');
    }

    public function stripServerOwnedSnapshot(): void
    {
        $this->columns = array_map(function ($column): array {
            $skeleton = [];

            foreach (self::SNAPSHOT_COLUMN_KEYS as $key) {
                $skeleton[$key] = data_get($column, $key);
            }

            return $skeleton;
        }, $this->columns);

        $perPage = data_get($this->setUp, 'footer.perPage');

        $this->setUp = $perPage === null ? [] : ['footer' => ['perPage' => $perPage]];

        // Every id of a Collection datasource, recalculated on each request: only the export reads it.
        $this->filtered = [];
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedSetUp(): array
    {
        return $this->withVirtualScroll($this->keyComponentsByName($this->setUp()));
    }

    /**
     * @param  iterable<mixed>  $components
     * @return array<string, mixed>
     */
    private function keyComponentsByName(iterable $components): array
    {
        $keyed = [];

        foreach ($components as $component) {
            $name = is_object($component) ? data_get($component, 'name') : null;

            if (is_string($name)) {
                $keyed[$name] = $component;
            }
        }

        return $keyed;
    }

    /** @param  array<string, mixed>  $incomingSetUp */
    private function overlayFooterPerPage(array $incomingSetUp): void
    {
        if (! isset($this->setUp['footer'])) {
            return;
        }

        $perPage = data_get($incomingSetUp, 'footer.perPage');

        if (! is_numeric($perPage)) {
            return;
        }

        $perPage = (int) $perPage;
        $allowed = (array) data_get($this->setUp, 'footer.perPageValues', []);

        if ($allowed !== [] && ! in_array($perPage, $allowed, true)) {
            return;
        }

        $maxPerPage = $this->maxPerPage();

        if ($maxPerPage > 0 && $perPage > $maxPerPage) {
            $perPage = $maxPerPage;
        }

        $footer = (array) data_get($this->setUp, 'footer', []);
        $footer['perPage'] = $perPage;
        $this->setUp['footer'] = $footer;
    }

    /** Zero or less: no limit. */
    private function maxPerPage(): int
    {
        $max = config('livewire-powergrid.max_per_page', config('turbine.max_per_page', 1000));

        return is_numeric($max) ? (int) $max : 1000;
    }

    /** @param  list<mixed>  $incomingColumns */
    private function overlayColumnHidden(array $incomingColumns): void
    {
        $hiddenByField = [];

        foreach ($incomingColumns as $column) {
            if ((bool) data_get($column, 'forceHidden')) {
                continue;
            }

            $hidden = (bool) data_get($column, 'hidden');

            foreach ($this->columnIdentityKeys($column) as $key) {
                $hiddenByField[$key] = $hidden;
            }
        }

        foreach ($this->columns as $index => $column) {
            if ((bool) data_get($column, 'forceHidden')) {
                continue;
            }

            foreach ($this->columnIdentityKeys($column) as $key) {
                if (array_key_exists($key, $hiddenByField)) {
                    data_set($column, 'hidden', $hiddenByField[$key]);
                    $this->columns[$index] = $column;

                    break;
                }
            }
        }
    }

    /**
     * Permute the listed columns among their own slots; unlisted and sticky columns keep their position.
     *
     * @param  array<array-key, mixed>  $fields  wanted order, by `field`
     */
    protected function reorderColumns(array $fields): void
    {
        $slots = [];
        $byField = [];

        foreach ($this->columns as $index => $column) {
            $field = data_get($column, 'field');

            if (is_string($field) && $field !== '' && ! isset($byField[$field]) && in_array($field, $fields, true) && $this->stickySide($column) === null) {
                $slots[] = $index;
                $byField[$field] = $column;
            }
        }

        $ordered = array_values(array_unique(array_filter($fields, static fn ($field) => is_string($field) && isset($byField[$field]))));

        $columns = $this->columns;

        foreach ($ordered as $i => $field) {
            $columns[$slots[$i]] = $byField[$field];
        }

        $this->columns = array_values($columns);
    }

    /** @return list<string> */
    private function columnIdentityKeys(mixed $column): array
    {
        $keys = [];

        foreach (['field', 'dataField'] as $attr) {
            $value = data_get($column, $attr);

            if (is_string($value) && $value !== '') {
                $keys[] = $value;
            }
        }

        return array_values(array_unique($keys));
    }

    protected function definition(): ?GridSchema
    {
        return null;
    }

    public function fields(): PowerGridFields
    {
        $definition = $this->definition();

        if ($definition === null) {
            return PowerGrid::fields();
        }

        $fields = PowerGrid::fields();

        // assigned directly: schema fields keep v7 escaping, only PowerGridFields::add() closures render raw
        foreach ($definition->fields()->fields as $name => $closure) {
            $fields->fields[$name] = $closure;
        }

        return $fields;
    }

    #[Computed]
    public function realPrimaryKey(): string
    {
        return $this->primaryKeyAlias ?? $this->primaryKey;
    }

    /** @var list<mixed>|null */
    private ?array $declaredColumnsCache = null;

    /** @var list<FilterBase>|null */
    private ?array $declaredFiltersCache = null;

    private bool $deferFilterInstantiation = false;

    /**
     * @deprecated since 7.x, override template() and return a Theme instance instead
     */
    public function customThemeClass(): ?string
    {
        return null;
    }

    /**
     * @return list<mixed>
     */
    public function declaredColumns(): array
    {
        return $this->declaredColumnsCache ??= array_values($this->columns());
    }

    public function hasResolvedColumns(): bool
    {
        return ! empty($this->declaredColumns());
    }

    /**
     * Server-declared filters, memoized once per request.
     *
     * @return list<FilterBase>
     */
    public function declaredFilters(): array
    {
        if ($this->deferFilterInstantiation && $this->declaredFiltersCache === null) {
            return [];
        }

        return $this->declaredFiltersCache ??= $this->filters();
    }

    /**
     * Run $callback without calling filters() (and its dataSource queries).
     * Used when morphing tbody/thead/pagination only — dropdown/flyout
     * filter UI is not in those partials.
     */
    protected function withoutFilterInstantiation(callable $callback): mixed
    {
        $this->deferFilterInstantiation = true;

        try {
            return $callback();
        } finally {
            $this->deferFilterInstantiation = false;
        }
    }

    /** @return array<string, list<string>> */
    public function relationSearch(): array
    {
        $definition = $this->definition();

        if ($definition === null) {
            return [];
        }

        $out = [];

        foreach ($definition->relationSearch() as $relation => $columns) {
            $out[$relation] = is_array($columns) ? array_values($columns) : [$columns];
        }

        return $out;
    }

    /** @return array<string, string> */
    public function searchMorphs(): array
    {
        return $this->definition()?->searchMorphs() ?? [];
    }

    /** @return list<mixed> */
    public function header(): array
    {
        return [];
    }

    public function headerControlsAlignClass(): string
    {
        return match (data_get($this->setUp, 'header.controlsAlign', 'right')) {
            'left' => 'mr-auto',
            'center' => 'mx-auto',
            default => 'ml-auto',
        };
    }

    /** @return array<string, mixed> */
    public function setUp(): array
    {
        return $this->keyComponentsByName($this->definition()?->setUp() ?? []);
    }

    /** @return list<mixed> */
    public function columns(): array
    {
        return array_values($this->definition()?->columns() ?? []);
    }

    /** @return list<FilterBase> */
    public function filters(): array
    {
        return array_values($this->definition()?->filters() ?? []);
    }

    /** @return array<string, mixed> */
    public function summarizeFormat(): array
    {
        return [];
    }

    /**
     * Named HTML snippets interpolated server-side for columns marked `template()`.
     *
     * @return array<string, string>
     */
    public function rowTemplates(): array
    {
        return [];
    }

    /**
     * Replace `{{ key }}` in a named row template. Values are escaped; markup in the template is kept.
     *
     * @param  array<string, mixed>|mixed  $payload  `['name' => ['key' => 'value']]`
     */
    public function renderRowTemplate(mixed $payload): ?string
    {
        if (! is_array($payload) || $payload === []) {
            return null;
        }

        $name = array_key_first($payload);
        $vars = $payload[$name] ?? null;

        if (! is_string($name) || $name === '' || ! is_array($vars)) {
            return null;
        }

        $template = $this->rowTemplates()[$name] ?? null;

        if (! is_string($template) || $template === '') {
            return null;
        }

        foreach ($vars as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $safe = e(is_scalar($value) || $value instanceof \Stringable ? (string) $value : '');
            $placeholder = (string) $key;
            $template = str_replace(
                ['{{ '.$placeholder.' }}', '{{'.$placeholder.'}}'],
                $safe,
                $template,
            );
        }

        return $template;
    }
}
