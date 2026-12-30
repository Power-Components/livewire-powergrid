<?php

namespace PowerComponents\LivewirePowerGrid\Providers;

use Closure;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Blaze\Blaze;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use PowerComponents\LivewirePowerGrid\Commands\{CreateCommand, GenerateThemeMetaCommand, PublishCommand};
use PowerComponents\LivewirePowerGrid\Lite\Components as LiteComponents;
use PowerComponents\LivewirePowerGrid\{PowerGridComponent, PowerGridManager};
use PowerComponents\LivewirePowerGrid\Support\CompatAliases;
use PowerComponents\LivewirePowerGrid\Support\Synth\PowerGridWireableSynth;
use PowerComponents\LivewirePowerGrid\Testing\TestActions;
use PowerComponents\LivewirePowerGrid\Themes\Tailwind;
use PowerComponents\Turbine\Components\Filters\FilterManager;
use PowerComponents\Turbine\Components\Rules\RuleManager;
use PowerComponents\Turbine\Contracts\Context;

/** @codeCoverageIgnore */
class PowerGridServiceProvider extends ServiceProvider
{
    private string $packageName = 'livewire-powergrid';

    private const array SERVER_ONLY_METHODS = [
        'onPluginUpdated',
        'afterEdit',
        'onUpdatedEditable',
        'onUpdatedToggleable',
        'afterFilterChanged',
        'transformRows',
        'transformQuery',
        'tabQuery',
        'beforeFilterBuilderApply',
        'validateFilterBuilder',
        'transformActions',
        'toDataArray',
        'toDataResponse',
        'datasource',
        'columns',
        'setUp',
        'header',
        'filters',
        'actions',
        'actionRules',
        'rowTemplates',
        'template',
        'resolvedSetUp',
        'delegateToPlugin',
        'pgPluginListener',
        'resolvePlugins',
        'getPlugins',
        'persist',
        'persistState',
        'showCheckBox',
        'selectedKeys',
        'selectedRecordsQuery',
        'virtualWindow',
        'blockedSelectionKeys',
        'showRadioButton',
        'scrubClientFilters',
        'stripServerOwnedSnapshot',
        'hydrateSummaries',
        'getPublicPropertiesDefinedInComponent',
    ];

    /** Properties of the grid that the browser changes. The others are set on the server. */
    private const array BROWSER_PROPERTIES = [
        'checkboxAll', 'checkboxValues', 'draftFilters', 'enabledFilters', 'filterBuilder', 'filters',
        'groupBy', 'groupDirection', 'multiSort', 'openedDetailIds', 'paginators', 'readyToLoad', 'search',
        'selectedAllRecords', 'selectedRow', 'showFilters', 'sortArray', 'sortDirection', 'sortField',
    ];

    /** Properties that the application adds to its component follow the rules of Livewire. */
    private static function browserMayUpdate(string $path): bool
    {
        $property = explode('.', $path)[0];

        return $path === 'setUp.footer.perPage'
            || in_array($property, self::BROWSER_PROPERTIES, true)
            || ! property_exists(PowerGridComponent::class, $property);
    }

    // `__call` would forward to any method, and Context methods are engine hooks, never client actions.
    private static function isServerOnly(string $method): bool
    {
        return (str_starts_with($method, '__') && $method !== '__dispatch')
            || str_starts_with($method, 'render')
            || in_array($method, self::SERVER_ONLY_METHODS, true)
            || method_exists(Context::class, $method);
    }

    public function boot(): void
    {
        if ($this->app->bound('livewire')) {
            app('livewire')->propertySynthesizer(PowerGridWireableSynth::class);

            \Livewire\before('call', function (mixed $component, string $method, mixed $params = []) {
                if ($component instanceof PowerGridComponent && $method === '__dispatch') {
                    \Livewire\invade($component)->dispatchingEvent = data_get($params, '0');
                }
            });

            \Livewire\on('call', function (mixed $component, string $method) {
                if ($component instanceof PowerGridComponent && self::isServerOnly($method)) {
                    throw new MethodNotFoundException($method);
                }
            });

            \Livewire\before('update', function (mixed $component, string $path): ?Closure {
                if (! $component instanceof PowerGridComponent) {
                    return null;
                }

                if (! self::browserMayUpdate($path)) {
                    throw new CannotUpdateLockedPropertyException($path);
                }

                return $path === 'setUp.footer.perPage'
                    ? fn () => \Livewire\invade($component)->rebindServerOwnedState()
                    : null;
            });
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PublishCommand::class]);
            $this->commands([CreateCommand::class]);
            $this->commands([GenerateThemeMetaCommand::class]);
        }

        Blade::directive('theme', function ($expression) {
            // Without a key it is Tailwind's CSS at-rule, like in Laravel's /up page.
            if (trim((string) $expression) === '') {
                return '@theme';
            }

            return "<?php echo theme($expression); ?>";
        });

        if (! $this->app->bound('powergrid.theme')) {
            $this->app->singleton('powergrid.theme', function ($app) {
                /** @var string $configured */
                $configured = config('livewire-powergrid.theme', Tailwind::class);

                return $app->make(PowerGridManager::resolveThemeClass($configured));
            });
        }

        $this->publishViews();
        $this->publishConfigs();
        $this->optimizeIconComponents();
        $this->registerLiteComponents();
        $this->loadTranslationsFrom(__DIR__.'/../../resources/lang', $this->packageName);

        // Register Blade and Livewire rule modifiers outside of framework-agnostic Turbine.
        RuleManager::registerModifiers([
            'bladeComponent',
            'detailView',
            'dispatch',
            'dispatchTo',
            'emit',
            'loop',
            'slot',
        ]);

        // Explicitly override Turbine's framework-agnostic Button macros in `boot()`
        // so PowerGrid's Livewire bindings always win regardless of provider registration order.
        Macros::actions();

        Testable::mixin(new TestActions());
    }

    public function register(): void
    {
        CompatAliases::register();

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

        Macros::columns();
        Macros::builder();

        foreach (PowerGridManager::$plugins as $plugin) {
            $plugin::boot();
        }
    }

    private function publishViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', $this->packageName);
        $this->loadViewsFrom(__DIR__.'/../Plugins', 'powergrid-plugins');

        $this->publishes([
            __DIR__.'/../../resources/views' => resource_path('views/vendor/'.$this->packageName),
        ], $this->packageName.'-views');

        Blade::anonymousComponentPath(
            __DIR__.'/../../resources/views/tests',
            'tests'
        );
    }

    private function optimizeIconComponents(): void
    {
        if (! $this->app->bound('blaze')) {
            return;
        }

        Blaze::optimize()->in(
            __DIR__.'/../../resources/views/components/icons',
            compile: true,
            memo: true,
            fold: true,
        );
    }

    private function publishConfigs(): void
    {
        $this->publishes([
            __DIR__.'/../../resources/config/livewire-powergrid.php' => config_path($this->packageName.'.php'),
        ], 'livewire-powergrid-config');

        $this->publishes([__DIR__.'/../../resources/lang' => lang_path('vendor/'.$this->packageName)], $this->packageName.'-lang');
    }

    private function registerLiteComponents(): void
    {
        Blade::component('pg-table', LiteComponents\Table::class);
        Blade::component('pg-columns', LiteComponents\Columns::class);
        Blade::component('pg-column', LiteComponents\Column::class);
        Blade::component('pg-rows', LiteComponents\Rows::class);
        Blade::component('pg-row', LiteComponents\Row::class);
        Blade::component('pg-cell', LiteComponents\Cell::class);
    }
}
