<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Button, Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\PowerGrid;
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

function stickyComponent(bool $sticky = true): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-sticky';

        public static bool $sticky = true;

        public function setUp(): array
        {
            $this->showCheckBox();

            return [PowerGrid::header()->showToggleColumns(), PowerGrid::footer()->showPerPage()];
        }

        public function datasource()
        {
            return Dish::query();
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name')->add('price')->add('calories')->add('total', fn () => 1);
        }

        public function columns(): array
        {
            return [
                Column::make('Id', 'id')->sticky(self::$sticky),
                Column::make('Name', 'name')->sticky(self::$sticky),
                Column::make('Price', 'price'),
                Column::make('Calories', 'calories'),
                Column::make('Total', 'total')->sticky(self::$sticky ? 'right' : false),
                Column::action('Action')->sticky(self::$sticky),
            ];
        }

        public function actions($row): array
        {
            return [Button::add('edit')->slot('Edit')];
        }
    };

    $component::$sticky = $sticky;

    return $component::class;
}

beforeEach(function () {
    Dish::query()->forceDelete();

    Dish::create(['name' => 'Pizza', 'price' => 45, 'in_stock' => true, 'category_id' => 1, 'calories' => 100, 'diet' => 1, 'stored_at' => '1', 'produced_at' => '2026-01-01']);
});

it('pins the checkbox and sticky columns to the left in header order', function () {
    $html = Livewire::test(stickyComponent())->html();

    expect($html)
        ->toContain('x-data="pgSticky"')
        ->toMatch('/<th[^>]*data-pg-sticky="left" data-pg-sticky-slot="0"[^>]*style="left: var\(--pg-sticky-0, 0px\)"/')
        ->toMatch('/<th[^>]*data-column="id"[^>]*data-pg-sticky="left" data-pg-sticky-slot="1"/')
        ->toMatch('/<th[^>]*data-column="name"[^>]*data-pg-sticky="left" data-pg-sticky-slot="2"/')
        ->toMatch('/<td[^>]*style="left: var\(--pg-sticky-1, 0px\);"[^>]*data-column="id" data-pg-sticky="left"/')
        ->toMatch('/<td[^>]*style="left: var\(--pg-sticky-2, 0px\);"[^>]*data-column="name" data-pg-sticky="left"/')
        ->toMatch('/<td wire:key="checkbox-row-[^"]*"[^>]*data-pg-sticky="left" style="left: var\(--pg-sticky-0, 0px\)"/')
        ->not->toMatch('/data-column="price"[^>]*data-pg-sticky/');
});

it('pins the actions column and right sticky columns to the right', function () {
    $html = Livewire::test(stickyComponent())->html();

    expect($html)
        ->toMatch('/<th[^>]*data-column="actions"[^>]*data-pg-sticky="right"/')
        ->toMatch('/<td[^>]*data-column="actions" data-pg-sticky="right"/')
        ->toMatch('/<td[^>]*data-column="total" data-pg-sticky="right"/')
        ->not->toContain('data-pg-sticky="right" data-pg-sticky-slot');
});

it('renders no sticky markup without sticky columns', function () {
    $html = Livewire::test(stickyComponent(false))->html();

    expect($html)
        ->not->toContain('data-pg-sticky')
        ->not->toContain('pgSticky');
});

it('keeps sticky columns in place when the columns panel reorders them', function () {
    $test = Livewire::test(stickyComponent())
        ->call('applyColumns', [
            ['field' => 'total', 'hidden' => false],
            ['field' => 'calories', 'hidden' => false],
            ['field' => 'name', 'hidden' => true],
            ['field' => 'price', 'hidden' => false],
            ['field' => 'id', 'hidden' => false],
        ]);

    $columns = collect($test->get('columns'));

    expect($columns->map(fn ($c) => data_get($c, 'field'))->all())->toBe(['id', 'name', 'calories', 'price', 'total', ''])
        ->and((bool) data_get($columns->firstWhere('field', 'name'), 'hidden'))->toBeTrue();
});

it('lists sticky columns in the columns panel without a reorder handle', function () {
    $html = Livewire::test(stickyComponent())->html();

    expect($html)
        ->toMatch('/data-pg-toggle-item[^>]*data-pinned[^>]*data-field="id"/')
        ->toMatch('/x-sort:item\s+data-pg-toggle-item[^>]*data-field="price"/')
        ->toContain('data-cy="toggle-field-id"')
        ->not->toContain('data-cy="toggle-handle-id"')
        ->not->toContain('data-cy="toggle-handle-total"')
        ->toContain('data-cy="toggle-handle-price"');
});
