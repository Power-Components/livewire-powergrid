<?php

namespace PowerComponents\LivewirePowerGrid\Themes;

use Closure;
use Illuminate\Support\Facades\Log;
use PowerComponents\LivewirePowerGrid\PowerGridManager;
use PowerComponents\LivewirePowerGrid\Support\ThemeManager;
use PowerComponents\LivewirePowerGrid\Themes\Components\ThemeBuilder;

/** @phpstan-consistent-constructor */
abstract class Theme
{
    /** @var array<string, mixed> */
    protected array $tokens = [];

    protected ?string $parentTheme = null;

    /** @var array<string, string> */
    protected static array $resolvedViews = [];

    public static function make(): static
    {
        return new static();
    }

    /** @return array<string, mixed>|ThemeBuilder */
    abstract public function struct(): array|ThemeBuilder;

    public function name(): string
    {
        return strval(str(static::class)->afterLast('\\')->kebab());
    }

    /**
     * Whether this theme uses PowerGrid's Alpine dropdown (`pgDropdown`).
     * Flux uses Livewire Flux JS (`<flux:dropdown>`) instead.
     */
    public function usesAlpineDropdown(): bool
    {
        return true;
    }

    /**
     * Whether this theme uses PowerGrid's Alpine export menu (`pgExport`).
     * Flux uses `<flux:dropdown>` / `<flux:menu>` and `$wire.checkboxValues`.
     */
    public function usesAlpineExport(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function views(): array
    {
        return [];
    }

    /** @param  array<string, mixed>  $overrides */
    public function merge(array $overrides): static
    {
        $this->tokens = array_replace_recursive($this->resolveTokens(), $overrides);

        return $this;
    }

    /** @return array<string, mixed> */
    public function resolveTokens(): array
    {
        if (empty($this->tokens)) {
            $struct = $this->struct();

            $tokens = $struct instanceof ThemeBuilder
                ? $struct->toArray()
                : $struct;

            if ($this->parentTheme && $this->parentTheme !== static::class) {
                /** @var Theme $parent */
                $parent = new $this->parentTheme();
                $parentTokens = $parent->resolveTokens();
                $tokens = array_replace_recursive($parentTokens, $tokens);
            }

            // Merge theme-level method overrides (e.g. filter())
            foreach ($this->themeTokenMethods() as $method) {
                if (method_exists($this, $method)) {
                    $extra = $this->{$method}();
                    if (! empty($extra)) {
                        $tokens = array_replace_recursive($tokens, $extra);
                    }
                }
            }

            // Merge plugin-contributed theme tokens
            foreach (PowerGridManager::$plugins as $plugin) {
                $pluginTokens = $plugin::themeTokens();
                if (! empty($pluginTokens)) {
                    $tokens = array_replace_recursive($tokens, $pluginTokens);
                }
            }

            /** @var array<string, mixed> $overrides */
            $overrides = config('livewire-powergrid.theme_overrides', []);
            if (is_array($overrides) && ! empty($overrides)) {
                $tokens = array_replace_recursive($tokens, $overrides);
            }

            $this->tokens = $tokens;
        }

        return $this->tokens;
    }

    protected function baseView(): ?string
    {
        return null;
    }

    /** @return array<string, mixed> */
    protected function section(string $group, Closure $callback): array
    {
        $builder = ThemeBuilder::make($this->name());

        $base = $this->baseView();
        if (filled($base)) {
            $builder->baseView($base);
        }

        $builder->{$group}($callback);

        /** @var array<string, mixed> $slice */
        $slice = $builder->toArray()[$group] ?? [];

        return [$group => $slice];
    }

    public function resolveView(string $alias): string
    {
        $cacheKey = static::class.'::'.$alias;

        if (isset(static::$resolvedViews[$cacheKey])) {
            return static::$resolvedViews[$cacheKey];
        }

        $resolved = $this->doResolveView($alias);
        static::$resolvedViews[$cacheKey] = $resolved;

        return $resolved;
    }

    protected function doResolveView(string $alias): string
    {
        if (($fromViews = $this->resolveFromViewsMap($alias)) !== null) {
            return $fromViews;
        }

        $tokens = $this->resolveTokens();
        $aliasNormalized = str_replace('-', '_', $alias);
        $rawBaseView = data_get($tokens, 'base_view');
        $baseView = is_string($rawBaseView) && $rawBaseView !== '' ? $rawBaseView : null;

        $resolved = $this->resolveFromTokens($alias, $aliasNormalized, $tokens, $baseView)
            ?? $this->resolveFromBaseView($alias, $aliasNormalized, $baseView)
            ?? $this->resolveFromParentTheme($alias)
            ?? $this->resolveFromStructure($alias, $aliasNormalized);

        if ($resolved !== null) {
            return $resolved;
        }

        if (config('app.debug')) {
            Log::debug('PowerGrid: unable to resolve theme view.', [
                'theme' => static::class,
                'alias' => $alias,
            ]);
        }

        return '';
    }

    protected function resolveFromViewsMap(string $alias): ?string
    {
        $views = $this->views();

        return isset($views[$alias]) && is_string($views[$alias]) ? $views[$alias] : null;
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    protected function resolveFromTokens(string $alias, string $aliasNormalized, array $tokens, ?string $baseView): ?string
    {
        $tokenView = $this->lookupTokenView($tokens, $aliasNormalized);

        if ($tokenView === null) {
            return null;
        }

        if ($baseView !== null && ! str_contains($tokenView, '::') && ! view()->exists($tokenView)) {
            $candidate = rtrim($baseView, '.').'.'.str_replace(['_', '/'], '.', $tokenView);

            if (view()->exists($candidate)) {
                return $candidate;
            }
        }

        if (! view()->exists($tokenView)) {
            $parentResolved = $this->resolveFromParentTheme($alias);

            if ($parentResolved !== null) {
                return $parentResolved;
            }
        }

        return $tokenView;
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    protected function lookupTokenView(array $tokens, string $aliasNormalized): ?string
    {
        $candidates = [
            $aliasNormalized,
            ! str_contains($aliasNormalized, '.')
                ? 'view_'.$aliasNormalized
                : str_replace('.', '.view_', $aliasNormalized),
            $aliasNormalized.'.view',
        ];

        if (str_contains($aliasNormalized, 'search')) {
            $candidates[] = str_replace('search', 'search_box', $aliasNormalized).'.view';
        }

        foreach (['header', 'table', 'footer'] as $prefix) {
            $candidates[] = $prefix.'.view_'.$aliasNormalized;
            $candidates[] = $prefix.'.'.$aliasNormalized.'.view';
        }

        foreach ($candidates as $path) {
            $value = data_get($tokens, $path);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    protected function resolveFromBaseView(string $alias, string $aliasNormalized, ?string $baseView): ?string
    {
        if ($baseView === null) {
            return null;
        }

        $baseViewPrefix = rtrim($baseView, '.').'.';

        foreach ([
            $baseViewPrefix.$alias,
            $baseViewPrefix.str_replace(['_', '.'], '-', $aliasNormalized),
        ] as $candidate) {
            if (view()->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function resolveFromParentTheme(string $alias): ?string
    {
        if ($this->parentTheme === null || $this->parentTheme === '' || $this->parentTheme === static::class) {
            return null;
        }

        /** @var Theme $parent */
        $parent = new $this->parentTheme();

        return $parent->resolveView($alias);
    }

    protected function resolveFromStructure(string $alias, string $aliasNormalized): ?string
    {
        $structurePath = 'livewire-powergrid::components.structure.';

        foreach ([
            $structurePath.$alias,
            $structurePath.str_replace(['_', '.'], '-', $aliasNormalized),
        ] as $candidate) {
            if (view()->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    public function get(string $key, string $default = ''): string
    {
        $tokens = $this->resolveTokens();
        $resolvedKey = ThemeManager::resolveTokenKey($tokens, $key);

        if ($resolvedKey === null) {
            return $default;
        }

        $value = data_get($tokens, $resolvedKey, $default);

        if (is_array($value)) {
            return $default;
        }

        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : $default;
    }

    /**
     * Returns theme token method names that this theme class provides.
     * Override in subclasses to add custom token providers.
     *
     * @return list<string>
     */
    protected function themeTokenMethods(): array
    {
        return ['layout', 'header', 'table', 'footer', 'cols', 'tabs', 'filter', 'editable', 'toggleable'];
    }

    /** @return array<string, mixed> */
    public function editable(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function filter(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function toggleable(): array
    {
        return [];
    }
}
