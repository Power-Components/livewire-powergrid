<?php

namespace PowerComponents\LivewirePowerGrid\Providers;

use Illuminate\Container\Container;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Pagination\{LengthAwarePaginator, Paginator};
use Illuminate\Support\Facades\{Blade, Event};
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\Builder;
use Laravel\Scout\Contracts\PaginatesEloquentModels;
use Livewire\Features\SupportLegacyModels\{EloquentCollectionSynth, EloquentModelSynth};
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\Commands\CheckDependenciesCommand;
use PowerComponents\LivewirePowerGrid\Commands\{CreateCommand, PublishCommand, UpdateCommand};
use PowerComponents\LivewirePowerGrid\Components\Actions\Macros;
use PowerComponents\LivewirePowerGrid\Components\Filters\FilterManager;
use PowerComponents\LivewirePowerGrid\Components\Rules\RuleManager;
use PowerComponents\LivewirePowerGrid\Support\PowerGridTableCache;
use PowerComponents\LivewirePowerGrid\Themes\ThemeManager;
use PowerComponents\LivewirePowerGrid\Traits\WithExport;
use PowerComponents\LivewirePowerGrid\{Livewire\LazyChild, Livewire\PerformanceCard, PowerGridComponent, PowerGridManager};

/** @codeCoverageIgnore */
class PowerGridServiceProvider extends ServiceProvider
{
    private string $packageName = 'livewire-powergrid';

    /** Methods that configure the grid on the server. */
    private const SERVER_ONLY_METHODS = [
        'datasource', 'columns', 'addColumns', 'setUp', 'header', 'filters', 'fields', 'template',
        'actions', 'actionRules', 'actionsFromView', 'relationSearch', 'searchMorphs', 'summarizeFormat',
        'noDataLabel', 'processNoDataLabel', 'listColumnForQueryString', 'getPublicPropertiesDefinedInComponent',
        'fillData', 'prepareToExport', 'runOnQueue', 'getExportBatchProperty',
        'applySorting', 'applySortingArray', 'applySoftDeletes',
        'onUpdatedEditable', 'onUpdatedToggleable', 'afterToggleDetail',
        'afterChangedBooleanFilter', 'afterChangedInputTextFilter', 'afterChangedMultiSelectFilter',
        'afterChangedNumberEndFilter', 'afterChangedNumberStartFilter', 'afterChangedSelectFilter',
        'persist', 'showCheckBox', 'showRadioButton',
    ];

    /** Properties of the grid that the browser changes. The others are set on the server. */
    private const BROWSER_PROPERTIES = [
        'checkboxAll', 'checkboxValues', 'filters', 'multiSort', 'paginators', 'search', 'selectedRow',
        'showFilters', 'sortArray', 'sortDirection', 'sortField',
    ];

    private const BROWSER_SET_UP = '/^setUp\.(footer\.(perPage|recordCount)|header\.showMessageSoftDeletes|detail\.state(\..+)?)$/D';

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([UpdateCommand::class]);
            $this->commands([PublishCommand::class]);
            $this->commands([CheckDependenciesCommand::class]);
            $this->commands([CreateCommand::class]);
        }

        $this->publishViews();
        $this->publishConfigs();
        $this->loadTranslationsFrom(__DIR__ . '/../../resources/lang', $this->packageName);

        Livewire::propertySynthesizer(EloquentModelSynth::class);
        Livewire::propertySynthesizer(EloquentCollectionSynth::class);

        \Livewire\on('call', function (mixed $component, string $method) {
            if (self::isGrid($component) && in_array($method, self::SERVER_ONLY_METHODS, true)) {
                throw new MethodNotFoundException($method);
            }
        });

        \Livewire\on('update', function (mixed $component, string $path) {
            if (is_object($component) && self::isGrid($component) && !self::browserMayUpdate($component, $path)) {
                throw new CannotUpdateLockedPropertyException($path);
            }
        });
    }

    private static function isGrid(mixed $component): bool
    {
        return $component instanceof PowerGridComponent || $component instanceof LazyChild;
    }

    /** Properties that the application adds to its component follow the rules of Livewire. */
    private static function browserMayUpdate(object $component, string $path): bool
    {
        $property = explode('.', $path)[0];

        if ($property === 'setUp') {
            return preg_match(self::BROWSER_SET_UP, $path) === 1;
        }

        if ($component instanceof LazyChild) {
            return false;
        }

        if ($property === 'softDeletes') {
            return (bool) data_get($component, 'setUp.header.softDeletes');
        }

        if (in_array($property, self::BROWSER_PROPERTIES, true)) {
            return true;
        }

        return !property_exists(PowerGridComponent::class, $property)
            && !(property_exists(WithExport::class, $property) && in_array(WithExport::class, class_uses_recursive($component), true));
    }

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../../resources/config/livewire-powergrid.php',
            $this->packageName
        );

        $file = __DIR__ . '/../functions.php';

        if (file_exists($file)) {
            require_once($file);
        }

        $this->app->alias(PowerGridManager::class, 'powergrid');
        $this->app->alias(ThemeManager::class, 'theme');
        $this->app->alias(RuleManager::class, 'rule');
        $this->app->alias(FilterManager::class, 'filter');

        Livewire::component('lazy-child', LazyChild::class);

        Event::listen(MigrationsEnded::class, fn () => PowerGridTableCache::forgetAll());

        if (class_exists(\Laravel\Pulse\Facades\Pulse::class)) {
            Livewire::component('powergrid-performance-card', PerformanceCard::class);
        }

        $this->macros();
    }

    private function publishViews(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', $this->packageName);

        $this->publishes([
            __DIR__ . '/../../resources/views' => resource_path('views/vendor/' . $this->packageName),
        ], $this->packageName . '-views');

        Blade::anonymousComponentPath(
            __DIR__ . '/../../resources/views/tests',
            'tests'
        );
    }

    private function publishConfigs(): void
    {
        $this->publishes([
            __DIR__ . '/../../resources/config/livewire-powergrid.php' => config_path($this->packageName . '.php'),
        ], 'livewire-powergrid-config');

        $this->publishes([__DIR__ . '/../../resources/lang' => lang_path('vendor/' . $this->packageName)], $this->packageName . '-lang');
    }

    private function macros(): void
    {
        Macros::boot();

        if (class_exists(\Laravel\Scout\Builder::class)) {
            Builder::macro('paginateSafe', function ($perPage = null, $pageName = 'page', $page = null) {
                $engine = $this->engine(); // @phpstan-ignore-line

                if ($engine instanceof PaginatesEloquentModels) {
                    return $engine->paginate($this, $perPage, $page)->appends('query', $this->query);
                }

                $page = $page ?: Paginator::resolveCurrentPage($pageName);

                $perPage = $perPage ?: $this->model->getPerPage();

                $results = $this->model->newCollection(
                    $engine->map(
                        $this,
                        $rawResults = $engine->paginate($this, $perPage, $page),
                        $this->model
                    )->all()
                );

                return Container::getInstance()->makeWith(LengthAwarePaginator::class, [
                    'items'       => $results,
                    'total'       => $engine->getTotalCount($rawResults),
                    'perPage'     => $perPage,
                    'currentPage' => $page,
                    'options'     => [
                        'path'     => Paginator::resolveCurrentPath(),
                        'pageName' => $pageName,
                    ],
                ])->appends('query', $this->query);
            });
        }
    }
}
