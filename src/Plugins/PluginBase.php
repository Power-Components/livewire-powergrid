<?php

namespace PowerComponents\LivewirePowerGrid\Plugins;

use Illuminate\Database\Eloquent\{Builder as EloquentBuilder, Model};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Laravel\Scout\Builder;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent};
use PowerComponents\Turbine\{Column as TurbineColumn, Turbine};
use PowerComponents\Turbine\DataSource\ProcessDataSource;
use PowerComponents\Turbine\DataSource\Support\Sql;
use stdClass;

/**
 * @phpstan-consistent-constructor
 */
abstract class PluginBase
{
    public function __construct(
        protected PowerGridComponent $component
    ) {}

    public static function make(PowerGridComponent $component): static
    {
        return new static($component);
    }

    /**
     * Boot the plugin (register macros, rule types, theme tokens, etc).
     * Called once at service provider level.
     */
    public static function boot(): void {}

    /**
     * Return the rule modifiers this plugin contributes to the rules engine.
     * Override in your plugin to register custom modifiers.
     *
     * @return list<string>
     */
    public static function ruleModifiers(): array
    {
        return [];
    }

    /**
     * Process rule data for the row. Plugins can extract their own
     * visibility/modifier data from the formatted rules array.
     * Returns key-value pairs to merge into the row's __turbine_rules entry.
     *
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    public function processRuleModifiers(array $rule, bool $apply): array
    {
        return [];
    }

    abstract public function name(): string;

    abstract public function isEnabled(): bool;

    /** @param  TurbineColumn|array<mixed>|stdClass  $column */
    public function handles(TurbineColumn|array|stdClass $column): bool
    {
        return false;
    }

    protected function isHandledField(mixed $field): bool
    {
        if (! is_string($field) || $field === '') {
            return false;
        }

        return $this->handledColumn($field) !== null;
    }

    /**
     * Whether the server-declared column for the given field is handled by
     * this plugin. Unlike handles(), this inspects columns() — the declared
     * definition — instead of the client-hydrated snapshot.
     */
    public function isDeclaredField(string $field): bool
    {
        return $this->handledColumn($field) !== null;
    }

    protected function scopedRow(string $id): ?object
    {
        $row = $this->scopedRecord($id);

        if ($row === false || $row === null) {
            return null;
        }

        return (object) ['__turbine_rules' => $this->component->prepareActionRulesForRows($row)];
    }

    /**
     * The record behind $id, reached through the component's own datasource and transformQuery() scope.
     * Null when the datasource does not return it.
     *
     * @return array<mixed>|object|false|null
     */
    protected function scopedRecord(string $id): array|object|false|null
    {
        if ($id === '' || str_contains($id, '.') || str_contains($id, '*')) {
            return null;
        }

        $datasource = ProcessDataSource::make($this->component)->resolveDatasource();
        $query = Turbine::applyTransformQuery($this->component, is_array($datasource) ? collect($datasource) : $datasource);

        // A relation datasource keeps its constraints in its underlying query.
        if ($query instanceof Relation) {
            $query = $query->getQuery();
        }

        if ($query instanceof Collection) {
            $row = $query->first(function ($row) use ($id) {
                $key = data_get($row, $this->component->realPrimaryKey());

                return is_scalar($key) && (string) $key === $id;
            });
        } elseif ($query instanceof EloquentBuilder || $query instanceof QueryBuilder) {
            /** @var EloquentBuilder<Model>|QueryBuilder $query */
            $query = Turbine::applySoftDeletes($this->component, $query);
            $row = Sql::findRow($query, $this->component->primaryKey, $id);
        } elseif ($query instanceof Builder) {
            $row = $this->scopedScoutRecord($query, $id);
        } else {
            return null;
        }

        return is_object($row) || is_array($row) ? $row : null;
    }

    /**
     * The record behind $id in a Scout search. The engine has to be able to filter by the key.
     *
     * @param  Builder<Model>  $query
     */
    protected function scopedScoutRecord(Builder $query, string $id): ?object
    {
        $query = clone $query;

        // Scout 10 keeps one condition per field.
        if (! array_key_exists($this->component->primaryKey, $query->wheres)) {
            $query->where($this->component->primaryKey, $id);
        }

        $row = $query->get()->first(function ($row) use ($id) {
            $key = data_get($row, $this->component->realPrimaryKey());

            return is_scalar($key) && (string) $key === $id;
        });

        return is_object($row) ? $row : null;
    }

    /** @return Column|array<mixed, mixed>|stdClass|null */
    protected function handledColumn(string $field): mixed
    {
        foreach ($this->component->declaredColumns() as $column) {
            if ($column instanceof Column || $column instanceof stdClass || is_array($column)) {
                if ($this->handles($column) && data_get($column, 'dataField', data_get($column, 'field')) === $field) {
                    return $column;
                }
            }
        }

        return null;
    }

    /** @param  TurbineColumn|array<string, mixed>|stdClass  $column */
    public function render(TurbineColumn|array|stdClass $column, mixed $row): ?string
    {
        return null;
    }

    /** @var array<string, string> */
    protected static array $assetCache = [];

    /**
     * Inline the plugin's scripts()/styles() once per component render.
     * Files are read from the local filesystem and cached across renders.
     */
    public function renderAssets(): string
    {
        $html = '';

        foreach ($this->scripts() as $file) {
            $source = self::readAsset($file);

            if ($source !== '') {
                $html .= '<script>'.$source.'</script>';
            }
        }

        foreach ($this->styles() as $file) {
            $source = self::readAsset($file);

            if ($source !== '') {
                $html .= '<style>'.$source.'</style>';
            }
        }

        return $html;
    }

    /**
     * Inline pg-alpine.js: plugin scripts call window.pgAlpine, and the app's
     * Vite bundle that defines it is a deferred module that runs after them.
     */
    public static function renderAlpineRuntime(): string
    {
        $source = self::readAsset(dirname(__DIR__, 2).'/resources/js/pg-alpine.js');

        return $source !== '' ? '<script>'.$source.'</script>' : '';
    }

    private static function readAsset(string $file): string
    {
        return self::$assetCache[$file] ??= is_file($file)
            ? (string) (file_get_contents($file) ?: '')
            : '';
    }

    /**
     * JavaScript files inlined once per page when this plugin is enabled.
     * Relative paths resolve from the plugin class directory.
     *
     * @return list<string>
     */
    public function scripts(): array
    {
        return [];
    }

    /**
     * Stylesheets inlined once per page when this plugin is enabled.
     * Relative paths resolve from the plugin class directory.
     *
     * @return list<string>
     */
    public function styles(): array
    {
        return [];
    }

    /**
     * Whether this plugin renders content into the given UI zone
     * (e.g. 'header', 'toolbar', 'footer'). Feature plugins that are not
     * bound to a column override this to inject their own UI.
     */
    public function handlesZone(string $zone): bool
    {
        return false;
    }

    /**
     * Render this plugin's content for the given UI zone. Return null to
     * render nothing. The plugin reads any needed state from $this->component.
     */
    public function renderZone(string $zone): ?string
    {
        return null;
    }

    /**
     * Reshape a filter record owned by this plugin before it is applied.
     * Return the record unchanged to pass, or null to drop the filter.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>|null
     */
    public function normalizeFilterRecord(string $field, array $record): ?array
    {
        return $record;
    }

    /** One filter was cleared: reset the widget this plugin owns for that field. */
    public function onFilterCleared(string $field, string $type): void {}

    /** Every filter was cleared at once. */
    public function onFiltersCleared(): void {}

    /** The draft was discarded: restore widgets to the applied filter values. */
    public function onFiltersRestored(): void {}

    /**
     * Return theme token overrides for this plugin.
     * Merged into the theme's resolved tokens.
     *
     * @return array<string, mixed>
     */
    public static function themeTokens(): array
    {
        return [];
    }
}
