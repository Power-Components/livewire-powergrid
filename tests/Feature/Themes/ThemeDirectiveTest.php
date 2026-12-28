<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Blade;

it('prints the classes of a theme token', function () {
    expect(Blade::render("<td class=\"@theme('table.layout.td')\"></td>"))
        ->toBe('<td class="'.theme('table.layout.td').'"></td>');
});

it('leaves the Tailwind @theme at-rule alone', function (string $css) {
    expect(Blade::render($css))->toBe($css);
})->with([
    'block' => ['<style>@theme { --font-sans: Figtree; }</style>'],
    'without space' => ['<style>@theme{ --font-sans: Figtree; }</style>'],
    'with modifier' => ['<style>@theme inline { --font-sans: Figtree; }</style>'],
]);

it('renders the health page of Laravel', function () {
    $foundation = dirname((string) (new ReflectionClass(Application::class))->getFileName());

    expect(view()->file($foundation.'/resources/health-up.blade.php', ['exception' => null])->render())
        ->toContain('Application up')
        ->toMatch('/@theme\s*{/');
});
