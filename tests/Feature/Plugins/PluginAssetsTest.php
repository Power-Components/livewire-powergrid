<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;

function pluginAssetsTable(array $setUp): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'plugin-assets';

        public static array $setUpItems = [];

        public function datasource()
        {
            return collect([['id' => 1, 'name' => 'Dish 1']]);
        }

        public function setUp(): array
        {
            return self::$setUpItems;
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('ID', 'id'), Column::make('Name', 'name')];
        }
    };

    $component::$setUpItems = $setUp;

    return $component::class;
}

it('inlines pg-alpine before plugin scripts that call window.pgAlpine', function () {
    $html = Livewire::test(pluginAssetsTable([PowerGrid::exportable('export')]))->html();

    $runtime = strpos($html, 'window.pgAlpine = window.pgAlpine ||');
    $dropdown = strpos($html, "window.pgAlpine.data('pgDropdown'");

    expect($dropdown)->not->toBeFalse()
        ->and($runtime)->not->toBeFalse()
        ->and($runtime)->toBeLessThan($dropdown)
        ->and(substr_count($html, 'window.pgAlpine = window.pgAlpine ||'))->toBe(1);
});

it('does not inline pg-alpine when no plugin ships scripts', function () {
    $html = Livewire::test(pluginAssetsTable([]))->html();

    expect($html)->not->toContain('window.pgAlpine = window.pgAlpine ||');
});
