<?php

namespace PowerComponents\LivewirePowerGrid\Tests\Feature\Themes;

use Illuminate\Support\Facades\Log;
use PowerComponents\LivewirePowerGrid\Themes\{ArrayTheme, DaisyUI, Flux, Tailwind};

it('resolves every theme_view() alias deterministically across Tailwind, Flux, DaisyUI, and parentless ArrayTheme', function () {
    $aliases = [
        'filter.boolean',
        'filter.date_picker',
        'filter.input_text',
        'filter.number',
        'filter.select',
        'filters.fields',
        'footer',
        'header',
        'header.enabled-filters',
        'header.export',
        'header.filter_builder',
        'header.filters',
        'header.loading',
        'header.message-soft-deletes',
        'header.multi-sort',
        'header.my_plugin',
        'header.search',
        'header.search-help',
        'header.soft-deletes',
        'header.toggle-columns',
        'pagination',
        'summarize',
        'table',
        'table.checkbox-all',
        'table.checkbox-row',
        'table.cols',
        'table.column-tooltip',
        'table.column-widths',
        'table.header',
        'table.inline-filters',
        'table.no-data-label',
        'table.radio-row',
        'table.resize-handle',
        'table.responsive-container',
        'table.row',
        'table.summarize',
        'table.tbody',
        'table.th-empty',
        'table.thead',
        'tabs',
        'toggle-detail',
        'toggle-detail-responsive',
    ];

    $themes = [
        'tailwind' => new Tailwind(),
        'flux' => new Flux(),
        'daisyui' => new DaisyUI(),
        'array' => new ArrayTheme([]),
    ];

    $actual = [];

    foreach ($themes as $themeName => $theme) {
        $actual[$themeName] = [];

        foreach ($aliases as $alias) {
            $actual[$themeName][$alias] = $theme->resolveView($alias);
        }
    }

    $snapshotPath = dirname(__DIR__, 2).'/Fixtures/snapshots/theme-view-resolution.json';

    if (! file_exists($snapshotPath)) {
        file_put_contents($snapshotPath, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    $expected = json_decode((string) file_get_contents($snapshotPath), true);

    expect($actual)->toBe($expected);
});

it('logs a debug warning when no strategy resolves a theme view', function () {
    $originalDebug = config('app.debug');
    config()->set('app.debug', true);

    Log::shouldReceive('debug')
        ->atLeast()
        ->once()
        ->with('PowerGrid: unable to resolve theme view.', \Mockery::on(
            fn (array $context): bool => ($context['alias'] ?? null) === 'non.existent.view.alias'
        ));

    try {
        expect((new ArrayTheme([]))->resolveView('non.existent.view.alias'))->toBe('');
    } finally {
        config()->set('app.debug', $originalDebug);
    }
});
