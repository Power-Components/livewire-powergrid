<?php

use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Button, Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

function resizeComponent(bool $resizable = true): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-resize';

        public static bool $resizable = true;

        public function setUp(): array
        {
            $this->resizableColumns(self::$resizable);
            $this->persist(['columns']);

            return [PowerGrid::footer()->showPerPage()];
        }

        public function datasource()
        {
            return Dish::query();
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name')->add('price');
        }

        public function columns(): array
        {
            return [
                Column::make('Id', 'id'),
                Column::make('Name', 'name', 'dishes.name'),
                Column::make('Price', 'price'),
                Column::action('Action'),
            ];
        }

        public function actions($row): array
        {
            return [Button::add('edit')->slot('Edit')];
        }
    };

    $component::$resizable = $resizable;

    return $component::class;
}

beforeEach(function () {
    config()->set('livewire-powergrid.persist_driver', 'session');

    Dish::query()->forceDelete();

    Dish::create(['name' => 'Pizza', 'price' => 45, 'in_stock' => true, 'category_id' => 1, 'calories' => 100, 'diet' => 1, 'stored_at' => '1', 'produced_at' => '2026-01-01']);
});

it('renders a resize handle on data columns only', function () {
    $html = Livewire::test(resizeComponent())->html();

    expect($html)
        ->toContain('x-data="pgColumnResize"')
        ->toContain('data-cy="resize-handle-id"')
        ->toContain('data-cy="resize-handle-name"')
        ->toContain('data-cy="resize-handle-price"')
        ->and(substr_count($html, 'data-pg-resize-handle'))->toBe(3);
});

it('renders no resize markup when resizable columns are off', function () {
    expect(Livewire::test(resizeComponent(false))->html())
        ->not->toContain('pgColumnResize')
        ->not->toContain('data-pg-resize-handle');
});

it('stores a clamped width, keyed by the cells data-column, and renders its rule', function () {
    $test = Livewire::test(resizeComponent())
        ->call('resizeColumn', 'name', 180.4)
        ->call('resizeColumn', 'price', 5)
        ->call('resizeColumn', 'id', 99999);

    expect($test->get('columnWidths'))->toBe(['name' => 180, 'price' => 48, 'id' => 2000])
        ->and($test->instance()->columnWidthsByKey())->toBe(['id' => 2000, 'dishes.name' => 180, 'price' => 48]);

    $html = Livewire::test(resizeComponent())->html();

    expect($html)->toContain('table[id="table_base_test-resize"]>tbody>tr>[data-column="dishes.name"]{box-sizing:border-box;width:180px;min-width:180px;max-width:180px')
        ->and($html)->toContain('aria-valuenow="180"');
});

it('restores the natural width with null', function () {
    $test = Livewire::test(resizeComponent())
        ->call('resizeColumn', 'name', 200)
        ->call('resizeColumn', 'name', null);

    expect($test->get('columnWidths'))->toBe([]);
});

it('ignores unknown, action and non resizable columns', function () {
    expect(Livewire::test(resizeComponent())
        ->call('resizeColumn', 'nope', 200)
        ->call('resizeColumn', 'actions', 200)
        ->get('columnWidths'))->toBe([])
        ->and(Livewire::test(resizeComponent(false))
            ->call('resizeColumn', 'name', 200)
            ->get('columnWidths'))->toBe([]);
});

it('persists the widths and restores them, dropping what no longer applies', function () {
    Livewire::test(resizeComponent())->call('resizeColumn', 'name', 150);

    expect(session('pg7:test-resize'))->toContain('"columnWidths":{"name":150}');

    session()->put('pg7:test-resize', json_encode(['columns' => [], 'columnWidths' => ['name' => 'x', 'price' => 10, 'gone' => 300, 'id' => 220]]));

    expect(Livewire::test(resizeComponent())->get('columnWidths'))->toBe(['id' => 220, 'price' => 48]);
});

it('clears the widths when the columns are reset', function () {
    expect(Livewire::test(resizeComponent())
        ->call('resizeColumn', 'name', 150)
        ->call('resizeColumn', 'price', 120)
        ->call('resetColumns')
        ->get('columnWidths'))->toBe([]);
});

it('does not let the browser write the widths directly', function () {
    Livewire::test(resizeComponent())->set('columnWidths', ['name' => 10]);
})->throws(CannotUpdateLockedPropertyException::class);

it('keeps the widths css inside its style element', function () {
    $component = Livewire::test(resizeComponent())->instance();
    $component->tableName = 'x"</style><script>';

    expect($component->columnWidthsCss())->not->toContain('</style')->not->toContain('<script');
});
