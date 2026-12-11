<?php

use Livewire\Livewire;
use PowerComponents\LivewirePowerGrid\{Column, PowerGridComponent, PowerGridFields};
use PowerComponents\LivewirePowerGrid\Facades\{Filter, PowerGrid};
use PowerComponents\LivewirePowerGrid\Tests\Concerns\Models\Dish;

function powerSearchComponent(): string
{
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-power-search';

        public function setUp(): array
        {
            return [PowerGrid::header()->showSearchInput()];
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
                Column::make('Name', 'name')->searchable(),
                Column::make('Price', 'price'),
            ];
        }

        public function filters(): array
        {
            return [
                Filter::number('price')->searchKey('price'),
                Filter::boolean('in_stock')->searchKey('stock'),
                Filter::inputText('name')->searchKey('name', ['name:pizza', '-name:"two words"']),
            ];
        }
    };

    return $component::class;
}

beforeEach(function () {
    Dish::query()->forceDelete();

    foreach ([['Power Pizza', 45, true], ['Power Pastel', 10, true], ['Power Coxinha', 8, false], ['Plain Sushi', 30, true]] as [$name, $price, $inStock]) {
        Dish::create(['name' => $name, 'price' => $price, 'in_stock' => $inStock, 'category_id' => 1, 'calories' => 100, 'diet' => 1, 'stored_at' => '1', 'produced_at' => '2026-01-01']);
    }
});

it('filters from the search field with declared keys', function () {
    Livewire::test(powerSearchComponent())
        ->set('search', 'power price:>=10 stock:true')
        ->assertSee('Power Pizza')
        ->assertSee('Power Pastel')
        ->assertDontSee('Power Coxinha')
        ->assertDontSee('Plain Sushi')
        ->set('search', '-name:power price:20..50')
        ->assertSee('Plain Sushi')
        ->assertDontSee('Power Pizza')
        ->set('search', 'name:"Power Pastel"')
        ->assertSee('Power Pastel')
        ->assertDontSee('Power Pizza');
});

it('keeps unknown keys as global search text', function () {
    Livewire::test(powerSearchComponent())
        ->set('search', 'color:red')
        ->assertDontSee('Power Pizza')
        ->assertDontSee('Plain Sushi');
});

it('lists the declared keys and their examples in the search help panel', function () {
    Livewire::test(powerSearchComponent())
        ->assertSeeHtml('pg-search-help')
        ->assertSee(trans('livewire-powergrid::datatable.power_search.hint'))
        ->assertSee('price:>100')
        ->assertSee('price:10..50')
        ->assertSee('stock:false')
        ->assertSee('-name:"two words"');
});

it('renders no help panel without search keys', function () {
    $component = new class() extends PowerGridComponent
    {
        public string $tableName = 'test-power-search-off';

        public function setUp(): array
        {
            return [PowerGrid::header()->showSearchInput()];
        }

        public function datasource()
        {
            return Dish::query();
        }

        public function fields(): PowerGridFields
        {
            return PowerGrid::fields()->add('id')->add('name');
        }

        public function columns(): array
        {
            return [Column::make('Name', 'name')->searchable()];
        }

        public function filters(): array
        {
            return [Filter::number('price')];
        }
    };

    Livewire::test($component::class)->assertDontSeeHtml('pg-search-help');
});
