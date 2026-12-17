<?php

namespace PowerComponents\LivewirePowerGrid\Support;

use Illuminate\Support\Arr;
use PowerComponents\LivewirePowerGrid\Themes\{Tailwind, Theme};

class ThemeManager
{
    /** @var array<string, string> */
    public const array TOKEN_ALIASES = [
        'table.checkbox.th' => 'checkbox.th',
        'table.checkbox.base' => 'checkbox.base',
        'table.checkbox.label' => 'checkbox.label',
        'table.checkbox.input' => 'checkbox.input',
        'checkbox.th' => 'table.checkbox.th',
        'checkbox.base' => 'table.checkbox.base',
        'checkbox.label' => 'table.checkbox.label',
        'checkbox.input' => 'table.checkbox.input',
        'table.radio.th' => 'radio.th',
        'table.radio.base' => 'radio.base',
        'table.radio.label' => 'radio.label',
        'table.radio.input' => 'radio.input',
        'radio.th' => 'table.radio.th',
        'radio.base' => 'table.radio.base',
        'radio.label' => 'table.radio.label',
        'radio.input' => 'table.radio.input',
    ];

    /** @var array<string, string> */
    protected static array $tokenCache = [];

    public static function current(): ?Theme
    {
        $theme = app()->bound('powergrid.theme') ? app('powergrid.theme') : null;

        return $theme instanceof Theme ? $theme : null;
    }

    public static function theme(string $key, string $default = ''): string
    {
        $theme = static::current();

        if ($theme === null) {
            return $default;
        }

        // Key the cache by theme identity so multiple themes in one request don't leak tokens.
        $cacheKey = $theme::class.'::'.$key;

        if (isset(static::$tokenCache[$cacheKey])) {
            return static::$tokenCache[$cacheKey];
        }

        $tokens = $theme->resolveTokens();
        $resolvedKey = self::resolveTokenKey($tokens, $key);

        if ($resolvedKey === null) {
            static::$tokenCache[$cacheKey] = $default;

            return $default;
        }

        $raw = data_get($tokens, $resolvedKey, $default);
        $value = is_scalar($raw) ? (string) $raw : $default;
        static::$tokenCache[$cacheKey] = $value;

        return $value;
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    public static function resolveTokenKey(array $tokens, string $key): ?string
    {
        if (Arr::has($tokens, $key)) {
            return $key;
        }

        $alias = self::TOKEN_ALIASES[$key] ?? null;

        if ($alias !== null && Arr::has($tokens, $alias)) {
            return $alias;
        }

        return null;
    }

    public static function view(string $alias): string
    {
        if ($alias === 'table.thead') {
            return 'livewire-powergrid::components.partials.thead';
        }

        if ($alias === 'table.tbody') {
            return 'livewire-powergrid::components.partials.tbody';
        }

        return (static::current() ?? new Tailwind())->resolveView($alias);
    }

    public static function clearCache(): void
    {
        static::$tokenCache = [];
    }
}
