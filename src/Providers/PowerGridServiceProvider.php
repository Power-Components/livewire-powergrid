<?php

namespace PowerComponents\LivewirePowerGrid\Providers;

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Support\Facades\{Blade, Event};
use Illuminate\Support\ServiceProvider;
use Laravel\Pulse\Facades\Pulse;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\Commands\{CreateCommand, PublishCommand, UpdateCommand};
use PowerComponents\LivewirePowerGrid\Components\Filters\FilterManager;
use PowerComponents\LivewirePowerGrid\Components\Rules\RuleManager;
use PowerComponents\LivewirePowerGrid\{DataSource\Processors\Database\Handlers\SearchHandler,
    DataSource\Processors\Database\Handlers\SearchHandlerContract,
    Livewire\Detail,
    Livewire\LazyChild,
    Livewire\PerformanceCard,
    PowerGridManager,
    Testing\TestActions};
use PowerComponents\LivewirePowerGrid\PowerGridComponent;
use PowerComponents\LivewirePowerGrid\Support\PowerGridTableCache;
use PowerComponents\LivewirePowerGrid\Traits\WithExport;

/** @codeCoverageIgnore */
class PowerGridServiceProvider extends ServiceProvider
{
    private string $packageName = 'livewire-powergrid';

    /** Methods that configure the grid on the server. */
    private const SERVER_ONLY_METHODS = [
        'datasource', 'columns', 'setUp', 'header', 'filters', 'actions', 'actionRules',
        'rowTemplates', 'template', 'fields', 'relationSearch', 'searchMorphs', 'customThemeClass',
        'transformQuery', 'transformRows', 'transformActions',
        'onUpdatedEditable', 'onUpdatedToggleable',
        'afterChangedBooleanFilter', 'afterChangedInputTextFilter', 'afterChangedMultiSelectFilter',
        'afterChangedNumberEndFilter', 'afterChangedNumberStartFilter', 'afterChangedSelectFilter',
        'prepareToExport', 'runOnQueue', 'prepareActionRulesForRows', 'prepareActionsResources',
        'prepareRowTemplates', 'resolveActionRules', 'storeActionsHeaderInJSWindow', 'dispatchActionsToJS',
        'getPublicPropertiesDefinedInComponent', 'persist', 'persistState',
        'showCheckBox', 'showRadioButton',
    ];

    /** Properties of the grid that the browser changes. The others are set on the server. */
    private const BROWSER_PROPERTIES = [
        'checkboxAll', 'checkboxValues', 'filters', 'multiSort', 'paginators', 'search', 'selectedRow',
        'showFilters', 'softDeletes', 'sortArray', 'sortDirection', 'sortField',
    ];

    private const BROWSER_SET_UP = '/^setUp\.(footer\.(perPage|recordCount)|header\.showMessageSoftDeletes)$/D';

    /** Properties that the application adds to its component follow the rules of Livewire. */
    private static function browserMayUpdate(PowerGridComponent $component, string $path): bool
    {
        $property = explode('.', $path)[0];

        if (in_array($property, self::BROWSER_PROPERTIES, true)) {
            return true;
        }

        if ($property === 'setUp') {
            return preg_match(self::BROWSER_SET_UP, $path) === 1;
        }

        return ! property_exists(PowerGridComponent::class, $property)
            && ! (property_exists(WithExport::class, $property) && in_array(WithExport::class, class_uses_recursive($component), true));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([UpdateCommand::class]);
            $this->commands([PublishCommand::class]);
            $this->commands([CreateCommand::class]);
        }

        $this->publishViews();
        $this->publishConfigs();
        $this->loadTranslationsFrom(__DIR__.'/../../resources/lang', $this->packageName);

        Testable::mixin(new TestActions());

        if ($this->app->bound('livewire')) {
            \Livewire\on('call', function (mixed $component, string $method) {
                if ($component instanceof PowerGridComponent && in_array($method, self::SERVER_ONLY_METHODS, true)) {
                    throw new MethodNotFoundException($method);
                }
            });

            \Livewire\on('update', function (mixed $component, string $path) {
                if ($component instanceof PowerGridComponent && ! self::browserMayUpdate($component, $path)) {
                    throw new CannotUpdateLockedPropertyException($path);
                }
            });
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../resources/config/livewire-powergrid.php',
            $this->packageName
        );

        $file = __DIR__.'/../functions.php';

        if (file_exists($file)) {
            require_once $file;
        }

        $this->app->alias(PowerGridManager::class, 'powergrid');
        $this->app->alias(RuleManager::class, 'rule');
        $this->app->alias(FilterManager::class, 'filter');

        Livewire::component('lazy-child', LazyChild::class);

        Event::listen(MigrationsEnded::class, fn () => PowerGridTableCache::forgetAll());

        if (class_exists(Pulse::class)) {
            Livewire::component('powergrid-performance-card', PerformanceCard::class);
        }

        Livewire::component('powergrid-detail', Detail::class);

        Macros::columns();
        Macros::actions();
        Macros::builder();

        $this->app->singleton(SupportLivewireVersions::class, fn () => new SupportLivewireVersions());

        $this->app->bind(SearchHandlerContract::class, function ($app, array $params) {
            return new SearchHandler($params['component']);
        });
    }

    private function publishViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', $this->packageName);

        $this->publishes([
            __DIR__.'/../../resources/views' => resource_path('views/vendor/'.$this->packageName),
        ], $this->packageName.'-views');

        Blade::anonymousComponentPath(
            __DIR__.'/../../resources/views/tests',
            'tests'
        );
    }

    private function publishConfigs(): void
    {
        $this->publishes([
            __DIR__.'/../../resources/config/livewire-powergrid.php' => config_path($this->packageName.'.php'),
        ], 'livewire-powergrid-config');

        $this->publishes([__DIR__.'/../../resources/lang' => lang_path('vendor/'.$this->packageName)], $this->packageName.'-lang');
    }
}
